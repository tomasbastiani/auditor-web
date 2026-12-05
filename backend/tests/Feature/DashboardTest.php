<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Audit;
use App\Models\Finding;
use App\Models\Report;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency = Agency::factory()->create(['monthly_audit_limit' => 50]);
        $this->user = User::factory()->create(['agency_id' => $this->agency->id, 'role' => 'member']);
    }

    private function site(string $domain, ?Agency $agency = null): Site
    {
        return Site::factory()->create(['agency_id' => ($agency ?? $this->agency)->id, 'domain' => $domain, 'start_url' => "https://{$domain}/"]);
    }

    private function audit(Site $site, int $overall, array $codes = [], string $createdAt = 'now', array $extra = []): Audit
    {
        $audit = Audit::factory()->completed(['overall' => $overall])->create(['site_id' => $site->id] + $extra);
        $audit->forceFill(['created_at' => now()->modify($createdAt)])->save();
        foreach ($codes as $code) {
            Finding::factory()->create(['audit_id' => $audit->id, 'code' => $code, 'title' => "Título {$code}"]);
        }

        return $audit;
    }

    public function test_empty_agency_gets_zeros_and_nulls(): void
    {
        $data = $this->actingAsUser($this->user)->getJson('/api/v1/dashboard')->assertOk()->json();

        $this->assertSame(['used' => 0, 'limit' => 50], $data['month']);
        $this->assertSame(0, $data['sites_count']);
        $this->assertSame(0, $data['audited_sites']);
        $this->assertNull($data['average_overall']);
        $this->assertSame(['red' => 0, 'amber' => 0, 'green' => 0], $data['distribution']);
        $this->assertSame([], $data['top_problems']);
        $this->assertSame([], $data['shared_links']);
        $this->assertSame([], $data['recent_audits']);
        $this->assertEquals(0, $data['ai_cost_month']);
    }

    public function test_metrics_use_latest_completed_audit_per_site(): void
    {
        $a = $this->site('a.test');
        $b = $this->site('b.test');
        $c = $this->site('c.test');
        $this->site('sin-auditar.test');

        $this->audit($a, 20, ['perf.slow_lcp'], '-40 days');
        $this->audit($a, 95, ['seo.missing_meta_description'], '-1 day');
        $this->audit($b, 60, ['seo.missing_meta_description', 'perf.slow_lcp']);
        $this->audit($c, 40, ['seo.missing_meta_description']);
        Audit::factory()->create(['site_id' => $c->id, 'status' => Audit::STATUS_FAILED, 'error_message' => 'x']);

        $data = $this->actingAsUser($this->user)->getJson('/api/v1/dashboard')->assertOk()->json();

        $this->assertSame(4, $data['sites_count']);
        $this->assertSame(3, $data['audited_sites']);
        $this->assertSame(65, $data['average_overall']); // (95 + 60 + 40) / 3
        $this->assertSame(['red' => 1, 'amber' => 1, 'green' => 1], $data['distribution']);
        $this->assertSame('seo.missing_meta_description', $data['top_problems'][0]['code']);
        $this->assertSame(3, $data['top_problems'][0]['count']);
        $this->assertSame(1, collect($data['top_problems'])->firstWhere('code', 'perf.slow_lcp')['count']);
        // La auditoría de hace 40 días no cuenta en el mes; la fallida sí
        $this->assertSame(4, $data['month']['used']);
        $this->assertCount(5, $data['recent_audits']);
        $this->assertSame(Audit::STATUS_FAILED, $data['recent_audits'][0]['status']);
    }

    public function test_top_problems_skip_dismissed_and_ai_suggestions(): void
    {
        $audit = $this->audit($this->site('a.test'), 50);
        Finding::factory()->create(['audit_id' => $audit->id, 'code' => 'seo.dismissed', 'status' => 'dismissed']);
        Finding::factory()->create(['audit_id' => $audit->id, 'code' => 'ux.ai_suggestion', 'is_suggestion' => true]);
        Finding::factory()->create(['audit_id' => $audit->id, 'code' => 'security.missing_hsts']);

        $codes = collect($this->actingAsUser($this->user)->getJson('/api/v1/dashboard')->json('top_problems'))->pluck('code')->all();

        $this->assertSame(['security.missing_hsts'], $codes);
    }

    public function test_shared_links_ai_cost_and_isolation(): void
    {
        $site = $this->site('a.test');
        $audit = $this->audit($site, 80, [], 'now', ['ai_cost' => 0.0123, 'ai_tokens_in' => 1000, 'ai_tokens_out' => 200]);
        $this->audit($site, 70, [], '-40 days', ['ai_cost' => 5]);
        Report::withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'audit_id' => $audit->id, 'share_enabled' => true, 'share_token' => str_repeat('a', 32), 'view_count' => 4]);
        $expired = $this->audit($this->site('b.test'), 80);
        Report::withoutGlobalScopes()->create(['agency_id' => $this->agency->id, 'audit_id' => $expired->id, 'share_enabled' => true, 'share_token' => str_repeat('b', 32), 'share_expires_at' => now()->subDay()]);

        $other = Agency::factory()->create();
        $otherAudit = $this->audit($this->site('otra.test', $other), 10, ['seo.otra'], 'now', ['ai_cost' => 9]);
        Report::withoutGlobalScopes()->create(['agency_id' => $other->id, 'audit_id' => $otherAudit->id, 'share_enabled' => true, 'share_token' => str_repeat('c', 32)]);

        $data = $this->actingAsUser($this->user)->getJson('/api/v1/dashboard')->assertOk()->json();

        $this->assertCount(1, $data['shared_links']);
        $this->assertSame('a.test', $data['shared_links'][0]['domain']);
        $this->assertSame(4, $data['shared_links'][0]['view_count']);
        $this->assertStringEndsWith('/informe/'.str_repeat('a', 32), $data['shared_links'][0]['share_url']);
        $this->assertEqualsWithDelta(0.0123, $data['ai_cost_month'], 0.00001);
        $this->assertSame(['in' => 1000, 'out' => 200], $data['ai_tokens_month']);
        $this->assertSame(2, $data['sites_count']);
        $this->assertNotContains('seo.otra', collect($data['top_problems'])->pluck('code')->all());
        $this->assertContains('a.test', collect($data['recent_audits'])->pluck('domain')->all());
        $this->assertNotContains('otra.test', collect($data['recent_audits'])->pluck('domain')->all());
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();
    }

    public function test_demo_seed_builds_audits_without_network(): void
    {
        $this->seed(DatabaseSeeder::class);

        $pixel = Agency::where('name', 'Estudio Pixel')->firstOrFail();
        $owner = User::where('email', 'owner@demo.test')->firstOrFail();
        $audits = Audit::withoutGlobalScopes()->where('agency_id', $pixel->id)->get();

        $this->assertSame(7, $audits->where('status', Audit::STATUS_COMPLETED)->count());
        $this->assertSame(1, $audits->where('status', Audit::STATUS_FAILED)->count());
        $this->assertTrue($audits->where('status', Audit::STATUS_COMPLETED)->every(fn (Audit $a) => $a->ai_driver === 'fake' && isset($a->scores['overall']) && $a->findings()->count() > 0));
        // Cada sitio mejora entre su primera y su última auditoría
        foreach ($audits->where('status', Audit::STATUS_COMPLETED)->groupBy('site_id') as $siteAudits) {
            $sorted = $siteAudits->sortBy('created_at')->values();
            $this->assertGreaterThan($sorted->first()->scores['overall'], $sorted->last()->scores['overall']);
        }
        $this->assertSame(1, Report::withoutGlobalScopes()->where('agency_id', $pixel->id)->where('share_enabled', true)->count());
        $this->assertSame(1, Audit::withoutGlobalScopes()->where('agency_id', '!=', $pixel->id)->where('status', Audit::STATUS_COMPLETED)->count());

        $data = $this->actingAsUser($owner)->getJson('/api/v1/dashboard')->assertOk()->json();
        $this->assertSame(3, $data['audited_sites']);
        $this->assertCount(1, $data['shared_links']);
        $this->assertNotEmpty($data['top_problems']);
    }
}
