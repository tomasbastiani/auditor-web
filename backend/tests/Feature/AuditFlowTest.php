<?php

namespace Tests\Feature;

use App\Jobs\RunAuditJob;
use App\Models\Agency;
use App\Models\Audit;
use App\Models\Site;
use App\Models\UsageEvent;
use App\Models\User;
use App\Services\Audit\AuditRunner;
use App\Services\Browser\WorkerException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AuditFlowTest extends TestCase
{
    use RefreshDatabase;

    private function fakeSite(): void
    {
        Http::fake([
            '*/robots.txt' => Http::response("User-agent: *\nDisallow:\nSitemap: https://ejemplo.test/sitemap.xml", 200, ['Content-Type' => 'text/plain']),
            '*/sitemap.xml' => Http::response('<?xml version="1.0"?><urlset></urlset>', 200, ['Content-Type' => 'application/xml']),
            'http://ejemplo.test/' => Http::response('', 301, ['Location' => 'https://ejemplo.test/']),
            '*' => Http::response('<html><head><title>x</title></head></html>', 200, ['Content-Type' => 'text/html']),
        ]);
    }

    public function test_post_audits_creates_site_and_queues_job(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $this->actingAsUser($user);

        $res = $this->postJson('/api/v1/audits', ['url' => 'www.ejemplo.test'])->assertCreated();
        $res->assertJsonPath('status', 'queued');
        $this->assertSame('ejemplo.test', Site::first()->domain);
        Queue::assertPushed(RunAuditJob::class, fn ($job) => $job->auditId === $res->json('id'));
        $this->assertSame(1, UsageEvent::withoutGlobalScopes()->where('type', 'AUDIT_REQUESTED')->count());

        // Reutiliza el sitio existente
        $this->postJson('/api/v1/audits', ['url' => 'https://ejemplo.test/contacto'])->assertCreated();
        $this->assertSame(1, Site::count());
    }

    public function test_post_audits_rejects_private_urls(): void
    {
        Queue::fake();
        $this->actingAsUser(User::factory()->create());
        $this->postJson('/api/v1/audits', ['url' => 'http://localhost'])->assertStatus(422)->assertJsonValidationErrors('url');
        $this->postJson('/api/v1/audits', ['url' => 'http://169.254.169.254'])->assertStatus(422);
        Queue::assertNothingPushed();
    }

    public function test_monthly_limit_is_enforced(): void
    {
        Queue::fake();
        $agency = Agency::factory()->create(['monthly_audit_limit' => 2]);
        $user = User::factory()->create(['agency_id' => $agency->id]);
        $this->actingAsUser($user);

        $this->postJson('/api/v1/audits', ['url' => 'uno.test'])->assertCreated();
        $this->postJson('/api/v1/audits', ['url' => 'dos.test'])->assertCreated();
        $this->postJson('/api/v1/audits', ['url' => 'tres.test'])
            ->assertStatus(422)
            ->assertJsonPath('errors.url.0', 'Llegaste al límite de 2 auditorías de este mes. El contador se reinicia el mes próximo.');
    }

    public function test_audits_of_previous_month_do_not_count(): void
    {
        Queue::fake();
        $agency = Agency::factory()->create(['monthly_audit_limit' => 1]);
        $site = Site::factory()->create(['agency_id' => $agency->id]);
        Audit::factory()->create(['site_id' => $site->id, 'created_at' => now()->subMonthNoOverflow()->startOfMonth()]);
        $this->actingAsUser(User::factory()->create(['agency_id' => $agency->id]));
        $this->postJson('/api/v1/audits', ['url' => 'nuevo.test'])->assertCreated();
    }

    public function test_job_success_with_fake_worker(): void
    {
        $this->fakeSite();
        $site = Site::factory()->create(['domain' => 'ejemplo.test', 'start_url' => 'https://ejemplo.test/']);
        $audit = Audit::factory()->create(['site_id' => $site->id]);

        (new RunAuditJob($audit->id))->handle(app(AuditRunner::class));

        $audit->refresh();
        $this->assertSame(Audit::STATUS_COMPLETED, $audit->status);
        $this->assertNotNull($audit->duration_ms);
        $this->assertCount(2, $audit->screenshots);
        $this->assertSame(1, UsageEvent::withoutGlobalScopes()->where('type', 'AUDIT_COMPLETED')->count());
    }

    public function test_job_timeout_marks_failed_with_message(): void
    {
        $this->fakeSite();
        $this->worker->throw = new WorkerException('El sitio no respondió en 60 segundos.', 'timeout');
        $audit = Audit::factory()->create();

        (new RunAuditJob($audit->id))->handle(app(AuditRunner::class));

        $audit->refresh();
        $this->assertSame(Audit::STATUS_FAILED, $audit->status);
        $this->assertSame('El sitio no respondió en 60 segundos.', $audit->error_message);
        $this->assertSame(1, UsageEvent::withoutGlobalScopes()->where('type', 'AUDIT_FAILED')->count());
    }

    public function test_job_process_error_marks_failed(): void
    {
        $this->fakeSite();
        $this->worker->throw = new WorkerException('El sitio rechazó la conexión o está caído', 'unreachable');
        $audit = Audit::factory()->create();
        (new RunAuditJob($audit->id))->handle(app(AuditRunner::class));
        $this->assertSame('El sitio rechazó la conexión o está caído', $audit->fresh()->error_message);
    }

    public function test_job_fails_when_redirect_goes_to_private_network(): void
    {
        Http::fake(['*' => Http::response('', 302, ['Location' => 'http://10.0.0.1/'])]);
        $audit = Audit::factory()->create();
        (new RunAuditJob($audit->id))->handle(app(AuditRunner::class));
        $audit->refresh();
        $this->assertSame(Audit::STATUS_FAILED, $audit->status);
        $this->assertStringContainsString('redes privadas', $audit->error_message);
        $this->assertEmpty($this->worker->calls);
    }

    public function test_retry_only_failed_audits(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $site = Site::factory()->create(['agency_id' => $user->agency_id]);
        $failed = Audit::factory()->create(['site_id' => $site->id, 'status' => 'failed', 'error_message' => 'x']);
        $done = Audit::factory()->completed()->create(['site_id' => $site->id]);
        $this->actingAsUser($user);

        $this->postJson("/api/v1/audits/{$failed->id}/retry")->assertOk()->assertJsonPath('status', 'queued');
        $this->assertNull($failed->fresh()->error_message);
        Queue::assertPushed(RunAuditJob::class);
        $this->postJson("/api/v1/audits/{$done->id}/retry")->assertStatus(422);
    }

    public function test_show_returns_progress_and_screenshot_urls(): void
    {
        $this->fakeSite();
        $user = User::factory()->create();
        $site = Site::factory()->create(['agency_id' => $user->agency_id, 'domain' => 'ejemplo.test', 'start_url' => 'https://ejemplo.test/']);
        $audit = Audit::factory()->create(['site_id' => $site->id]);
        app(AuditRunner::class)->run($audit->id);

        $this->actingAsUser($user);
        $res = $this->getJson("/api/v1/audits/{$audit->id}")->assertOk();
        $url = $res->json('screenshots.0.url');
        $this->assertStringContainsString('signature=', $url);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        // Sin firma no se sirve
        $this->get("/api/v1/audits/{$audit->id}/screenshots/desktop")->assertStatus(403);
    }

    public function test_stale_running_audits_are_failed(): void
    {
        $audit = Audit::factory()->create(['status' => 'running', 'started_at' => now()->subMinutes(30)]);
        $fresh = Audit::factory()->create(['status' => 'running', 'started_at' => now()->subMinute()]);
        $this->artisan('audits:fail-stale')->assertSuccessful();
        $this->assertSame('failed', $audit->fresh()->status);
        $this->assertSame('running', $fresh->fresh()->status);
    }

    public function test_user_cannot_see_or_retry_other_agency_audits(): void
    {
        $audit = Audit::factory()->create(['status' => 'failed']);
        $this->actingAsUser(User::factory()->create());
        $this->getJson("/api/v1/audits/{$audit->id}")->assertNotFound();
        $this->postJson("/api/v1/audits/{$audit->id}/retry")->assertNotFound();
        $this->getJson('/api/v1/audits')->assertJsonPath('meta.total', 0);
        $this->postJson("/api/v1/sites/{$audit->site_id}/audits")->assertNotFound();
    }
}
