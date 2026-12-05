<?php

namespace Tests\Feature;

use App\Jobs\GenerateReportPdfJob;
use App\Models\Agency;
use App\Models\Audit;
use App\Models\AuditScreenshot;
use App\Models\Finding;
use App\Models\Report;
use App\Models\Site;
use App\Models\UsageEvent;
use App\Models\User;
use App\Services\Browser\WorkerException;
use App\Services\Report\PdfRenderer;
use App\Services\Report\ReportPlanner;
use App\Support\CurrentAgency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportSharingTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $user;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency = Agency::factory()->create(['hourly_rate' => 30, 'currency' => 'USD', 'name' => 'Estudio Pixel']);
        $this->user = User::factory()->create(['agency_id' => $this->agency->id, 'role' => 'member']);
        $this->site = Site::factory()->create(['agency_id' => $this->agency->id, 'domain' => 'panaderia.test', 'start_url' => 'https://panaderia.test/']);
    }

    private function audit(array $scores = [], array $codes = ['seo.missing_meta_description'], ?string $createdAt = null): Audit
    {
        $audit = Audit::factory()->completed($scores)->create(['site_id' => $this->site->id] + ($createdAt ? ['created_at' => $createdAt] : []));
        foreach ($codes as $i => $code) {
            Finding::factory()->create(['audit_id' => $audit->id, 'code' => $code, 'title' => "Problema {$code}", 'impact' => 5 - min($i, 3)]);
        }
        app(ReportPlanner::class)->recalculate($audit);

        return $audit->fresh();
    }

    private function publicGet(string $url)
    {
        CurrentAgency::clear();
        $this->app['auth']->forgetGuards();

        return $this->getJson($url);
    }

    // ───────────── Link público ─────────────

    public function test_share_creates_link_and_public_view_hides_internal_data(): void
    {
        $audit = $this->audit();
        Finding::factory()->create(['audit_id' => $audit->id, 'code' => 'seo.x', 'status' => 'dismissed', 'title' => 'Descartado']);
        $this->actingAsUser($this->user);

        $meta = $this->postJson("/api/v1/audits/{$audit->id}/share", ['show_costs' => false])->assertOk()->json();
        $this->assertTrue($meta['share_enabled']);
        $this->assertTrue($meta['share_active']);
        $this->assertFalse($meta['show_costs']);
        $this->assertMatchesRegularExpression('#^http://localhost:4300/informe/[A-Za-z0-9]{32}$#', $meta['share_url']);
        $token = basename($meta['share_url']);
        $this->assertSame(1, UsageEvent::withoutGlobalScopes()->where('type', UsageEvent::REPORT_SHARED)->count());

        $res = $this->publicGet("/api/v1/public/reports/{$token}")->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertArrayNotHasKey('report', $res->json());
        $this->assertArrayNotHasKey('error_message', $res->json('audit'));
        $this->assertArrayNotHasKey('tokens_in', $res->json('ai'));
        $this->assertFalse($res->json('show_costs'));
        $this->assertNull($res->json('top_table.0.cost_min'));
        $this->assertNull($res->json('totals.cost_min'));
        $this->assertArrayNotHasKey('status', $res->json('top_table.0'));
        $this->assertNotContains('Descartado', collect($res->json('findings_by_dimension.seo'))->pluck('title')->all());
        $this->assertSame('Estudio Pixel', $res->json('agency.name'));

        $this->publicGet("/api/v1/public/reports/{$token}")->assertOk();
        $this->assertSame(2, Report::withoutGlobalScopes()->where('audit_id', $audit->id)->value('view_count'));
        $this->assertSame(2, UsageEvent::withoutGlobalScopes()->where('type', UsageEvent::REPORT_VIEWED)->count());
    }

    public function test_public_screenshots_are_served_by_token(): void
    {
        $audit = $this->audit();
        Storage::disk(config('auditor.disk'))->put("audits/{$audit->id}/desktop.png", 'png');
        AuditScreenshot::create(['audit_id' => $audit->id, 'device' => 'desktop', 'path' => "audits/{$audit->id}/desktop.png", 'width' => 10, 'height' => 10]);
        $this->actingAsUser($this->user);
        $token = basename($this->postJson("/api/v1/audits/{$audit->id}/share")->json('share_url'));

        $res = $this->publicGet("/api/v1/public/reports/{$token}");
        $this->assertSame("/api/v1/public/reports/{$token}/screenshots/desktop", $res->json('screenshots.0.url'));
        $this->publicGet("/api/v1/public/reports/{$token}/screenshots/desktop")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->publicGet("/api/v1/public/reports/{$token}/screenshots/mobile")->assertNotFound();
        $this->publicGet("/api/v1/public/reports/{$token}/screenshots/..%2F..%2F.env")->assertNotFound();
        $this->publicGet('/api/v1/public/reports/'.str_repeat('a', 32).'/screenshots/desktop')->assertNotFound();
    }

    public function test_revoked_regenerated_and_expired_links_return_404(): void
    {
        $audit = $this->audit();
        $this->actingAsUser($this->user);
        $first = basename($this->postJson("/api/v1/audits/{$audit->id}/share")->json('share_url'));

        // Regenerar: el link viejo deja de funcionar
        $second = basename($this->postJson("/api/v1/audits/{$audit->id}/share", ['regenerate' => true])->json('share_url'));
        $this->assertNotSame($first, $second);
        $this->publicGet("/api/v1/public/reports/{$first}")->assertNotFound()->assertJsonPath('message', 'Este informe no está disponible.');
        $this->publicGet("/api/v1/public/reports/{$second}")->assertOk();

        // Revocar
        $this->actingAsUser($this->user);
        $this->deleteJson("/api/v1/audits/{$audit->id}/share")->assertOk()->assertJsonPath('share_enabled', false);
        $this->publicGet("/api/v1/public/reports/{$second}")->assertNotFound();

        // Volver a activar mantiene el mismo link; con vencimiento, después de la fecha da 404
        $this->actingAsUser($this->user);
        $meta = $this->postJson("/api/v1/audits/{$audit->id}/share", ['expires_at' => now()->addDays(2)->toIso8601String()])->json();
        $this->assertSame($second, basename($meta['share_url']));
        $this->publicGet("/api/v1/public/reports/{$second}")->assertOk();
        $this->travel(3)->days();
        $this->publicGet("/api/v1/public/reports/{$second}")->assertNotFound();

        $this->publicGet('/api/v1/public/reports/no-existe')->assertNotFound();
    }

    public function test_share_validation_and_isolation(): void
    {
        $audit = $this->audit();
        $queued = Audit::factory()->create(['site_id' => $this->site->id]);
        $this->actingAsUser($this->user);

        $this->postJson("/api/v1/audits/{$audit->id}/share", ['expires_at' => now()->subDay()->toIso8601String()])
            ->assertStatus(422)->assertJsonPath('errors.expires_at.0', 'La fecha de vencimiento tiene que ser futura.');
        $this->postJson("/api/v1/audits/{$queued->id}/share")->assertStatus(422);

        $stranger = User::factory()->create(['agency_id' => Agency::factory()->create()->id]);
        $this->actingAsUser($stranger);
        CurrentAgency::clear();
        $this->postJson("/api/v1/audits/{$audit->id}/share")->assertNotFound();
        $this->postJson("/api/v1/audits/{$audit->id}/report/pdf")->assertNotFound();
        $this->getJson("/api/v1/audits/{$audit->id}/report/pdf")->assertNotFound();
    }

    public function test_internal_report_includes_share_and_pdf_status(): void
    {
        $audit = $this->audit();
        $this->actingAsUser($this->user);
        $this->getJson("/api/v1/audits/{$audit->id}")
            ->assertJsonPath('report.report.share_enabled', false)
            ->assertJsonPath('report.report.pdf_status', null)
            ->assertJsonPath('report.report.show_costs', true);
    }

    // ───────────── PDF ─────────────

    public function test_pdf_is_generated_in_queue_and_downloaded(): void
    {
        Queue::fake();
        $audit = $this->audit();
        $this->actingAsUser($this->user);

        $this->getJson("/api/v1/audits/{$audit->id}/report/pdf")->assertNotFound();
        $this->postJson("/api/v1/audits/{$audit->id}/report/pdf")->assertStatus(202)->assertJsonPath('pdf_status', 'pending');
        Queue::assertPushed(GenerateReportPdfJob::class, fn ($job) => $job->auditId === $audit->id);

        (new GenerateReportPdfJob($audit->id, $this->user->id))->handle(app(PdfRenderer::class), app(\App\Services\UsageService::class));

        $res = $this->getJson("/api/v1/audits/{$audit->id}/report/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('informe-panaderia-test-', $res->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertFalse(Storage::disk(config('auditor.disk'))->exists("audits/{$audit->id}/report.html"), 'el HTML temporal se borra');
        $this->getJson("/api/v1/audits/{$audit->id}")->assertJsonPath('report.report.pdf_status', 'ready')->assertJsonPath('report.report.pdf_stale', false);
        $this->assertSame(1, UsageEvent::withoutGlobalScopes()->where('type', UsageEvent::REPORT_PDF_GENERATED)->count());

        // Editar un hallazgo deja el PDF desactualizado
        $this->travel(5)->seconds();
        $finding = Finding::withoutGlobalScopes()->where('audit_id', $audit->id)->first();
        $this->patchJson("/api/v1/findings/{$finding->id}", ['title' => 'Otro título'])->assertOk();
        $this->getJson("/api/v1/audits/{$audit->id}")->assertJsonPath('report.report.pdf_stale', true);
    }

    public function test_pdf_failure_is_recorded(): void
    {
        $audit = $this->audit();
        $this->worker->throwPdf = new WorkerException('No se pudo generar el PDF.', 'pdf_error');
        $this->actingAsUser($this->user);
        $this->postJson("/api/v1/audits/{$audit->id}/report/pdf")->assertStatus(202); // cola sync en tests

        $this->getJson("/api/v1/audits/{$audit->id}")->assertJsonPath('report.report.pdf_status', 'failed');
    }

    public function test_pdf_html_escapes_site_content_and_respects_cost_setting(): void
    {
        $audit = $this->audit();
        Finding::withoutGlobalScopes()->where('audit_id', $audit->id)->update(['title' => '<script>alert(1)</script> Título']);
        app(ReportPlanner::class)->recalculate($audit);

        $html = app(PdfRenderer::class)->html($audit, true, $this->agency);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; Título', $html);
        $this->assertStringContainsString('US$ 15 – US$ 30', $html);
        $this->assertStringContainsString('Resolvé esto primero', $html);
        $this->assertStringContainsString('Auditoría automatizada y pasiva', $html);

        $noCosts = app(PdfRenderer::class)->html($audit, false, $this->agency);
        $this->assertStringNotContainsString('US$', $noCosts);
    }

    public function test_pdf_embeds_screenshots(): void
    {
        $audit = $this->audit();
        $png = file_get_contents(self::fixture('worker/bad/desktop.png'));
        Storage::disk(config('auditor.disk'))->put("audits/{$audit->id}/desktop.png", $png);
        AuditScreenshot::create(['audit_id' => $audit->id, 'device' => 'desktop', 'path' => "audits/{$audit->id}/desktop.png", 'width' => 1366, 'height' => 900]);

        $html = app(PdfRenderer::class)->html($audit, true, $this->agency);
        $this->assertStringContainsString('src="data:image/jpeg;base64,', $html);
        $this->assertStringNotContainsString('/api/v1/', $html, 'sin URLs externas: el worker bloquea todo lo que no sea data: o file:');
    }

    // ───────────── Comparación ─────────────

    public function test_compare_two_audits_of_the_same_site(): void
    {
        $old = $this->audit(['overall' => 50, 'performance' => 40, 'seo' => 60], ['seo.a', 'seo.b', 'perf.c'], now()->subDays(10)->toDateTimeString());
        Finding::factory()->create(['audit_id' => $old->id, 'code' => 'ux.ai_suggestion', 'is_suggestion' => true, 'source' => 'ai']);
        $new = $this->audit(['overall' => 65, 'performance' => 70, 'seo' => 55, 'ux' => 80], ['seo.b', 'perf.c', 'security.d']);
        $this->actingAsUser($this->user);

        $res = $this->getJson("/api/v1/audits/{$new->id}/compare/{$old->id}")->assertOk();
        $res->assertJsonPath('score_diff.overall', 15)
            ->assertJsonPath('score_diff.performance', 30)
            ->assertJsonPath('score_diff.seo', -5)
            ->assertJsonPath('score_diff.ux', null)
            ->assertJsonPath('base.id', $new->id)
            ->assertJsonPath('other.id', $old->id);
        $this->assertSame(['seo.a'], collect($res->json('resolved'))->pluck('code')->all());
        $this->assertSame(['security.d'], collect($res->json('new'))->pluck('code')->all());
        $this->assertEqualsCanonicalizing(['seo.b', 'perf.c'], collect($res->json('persistent'))->pluck('code')->all());

        // El informe incluye la comparación con la auditoría anterior
        $this->getJson("/api/v1/audits/{$new->id}")->assertJsonPath('report.comparison.other.id', $old->id);
        $this->getJson("/api/v1/audits/{$old->id}")->assertJsonPath('report.comparison', null);
    }

    public function test_compare_rejects_other_sites_and_incomplete_audits(): void
    {
        $a = $this->audit();
        $otherSite = Site::factory()->create(['agency_id' => $this->agency->id]);
        $b = Audit::factory()->completed()->create(['site_id' => $otherSite->id]);
        $queued = Audit::factory()->create(['site_id' => $this->site->id]);
        $this->actingAsUser($this->user);

        $this->getJson("/api/v1/audits/{$a->id}/compare/{$b->id}")->assertStatus(422);
        $this->getJson("/api/v1/audits/{$a->id}/compare/{$queued->id}")->assertStatus(422);
        $this->getJson("/api/v1/audits/{$a->id}/compare/{$a->id}")->assertStatus(422);

        $foreign = Audit::factory()->completed()->create();
        $this->getJson("/api/v1/audits/{$a->id}/compare/{$foreign->id}")->assertNotFound();
    }
}
