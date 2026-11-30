<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Audit;
use App\Models\Finding;
use App\Models\FindingType;
use App\Models\Site;
use App\Services\AgencyProvisioner;
use App\Services\Analyzers\AccessibilityAnalyzer;
use App\Services\Audit\AuditRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AnalysisPipelineTest extends TestCase
{
    use RefreshDatabase;

    private function agencyWithCatalog(): Agency
    {
        $agency = Agency::factory()->create();
        app(AgencyProvisioner::class)->copyCatalog($agency);

        return $agency;
    }

    private function runBadAudit(Agency $agency): Audit
    {
        $this->worker->fixtureDir = self::fixture('worker/bad');
        Http::fake([
            '*/robots.txt' => Http::response('', 404),
            '*/sitemap*' => Http::response('', 404),
            '*' => Http::response('<html></html>', 200, ['Content-Type' => 'text/html']),
        ]);
        $site = Site::factory()->create(['agency_id' => $agency->id, 'domain' => 'panaderia-demo.test', 'start_url' => 'https://panaderia-demo.test/']);
        $audit = Audit::factory()->create(['site_id' => $site->id]);
        app(AuditRunner::class)->run($audit->id);

        return $audit->fresh();
    }

    public function test_every_code_emitted_by_analyzers_exists_in_catalog(): void
    {
        $catalog = AgencyProvisioner::defaultCatalog();
        $codes = [];
        foreach (glob(app_path('Services/Analyzers/*.php')) as $file) {
            preg_match_all("/'((?:perf|seo|a11y|security|marketing|tech)\.[a-z_]+)'/", file_get_contents($file), $m);
            $codes = array_merge($codes, $m[1]);
        }
        $codes = array_unique(array_merge($codes, array_values(AccessibilityAnalyzer::MAP)));
        $this->assertGreaterThan(40, count($codes));
        foreach ($codes as $code) {
            $this->assertArrayHasKey($code, $catalog, "El código {$code} no está en el catálogo");
            $row = $catalog[$code];
            $this->assertTrue($row['impact'] >= 1 && $row['impact'] <= 5);
            $this->assertTrue($row['effort'] >= 1 && $row['effort'] <= 5);
            $this->assertLessThanOrEqual($row['hours'][1], $row['hours'][0]);
        }
        $this->assertArrayHasKey('ux.ai_suggestion', $catalog);
        $this->assertArrayHasKey('content.ai_suggestion', $catalog);
    }

    public function test_full_job_with_bad_site_fixture_creates_findings_and_scores(): void
    {
        $agency = $this->agencyWithCatalog();
        $audit = $this->runBadAudit($agency);

        $this->assertSame(Audit::STATUS_COMPLETED, $audit->status, (string) $audit->error_message);
        $this->assertSame(68, $audit->scores['performance']);
        $this->assertSame(41, $audit->scores['accessibility']);
        $this->assertArrayNotHasKey('ux', $audit->scores);
        $this->assertNotNull($audit->scores['overall']);
        $codes = Finding::withoutGlobalScopes()->where('audit_id', $audit->id)->pluck('code')->all();
        foreach (['perf.unoptimized_images', 'a11y.color_contrast', 'seo.missing_meta_description', 'seo.h1_count', 'seo.missing_robots_txt', 'security.server_version_exposed', 'security.insecure_cookies', 'tech.outdated_jquery', 'marketing.no_analytics'] as $c) {
            $this->assertContains($c, $codes, "Falta {$c}");
        }
        $names = array_column($audit->tech_stack, 'name');
        $this->assertContains('WordPress', $names);
        $this->assertContains('Apache', $names);
        $this->assertNotNull($audit->metrics['performance']['lcp_ms']);

        // Los textos salen del catálogo de la agencia
        $f = Finding::withoutGlobalScopes()->where('audit_id', $audit->id)->where('code', 'perf.unoptimized_images')->first();
        $this->assertSame('Las imágenes hacen que tu sitio cargue lento en celulares', $f->title);
        $this->assertNotNull($f->finding_type_id);
        $this->assertSame('critical', $f->severity); // impacto 5
    }

    public function test_agency_catalog_edits_and_inactive_types_are_respected(): void
    {
        $agency = $this->agencyWithCatalog();
        FindingType::withoutGlobalScopes()->where('agency_id', $agency->id)->where('code', 'seo.missing_twitter_card')->update(['is_active' => false]);
        FindingType::withoutGlobalScopes()->where('agency_id', $agency->id)->where('code', 'marketing.no_analytics')
            ->update(['default_title' => 'Título propio de la agencia', 'hours_min' => 3, 'hours_max' => 5]);

        $audit = $this->runBadAudit($agency);
        $codes = Finding::withoutGlobalScopes()->where('audit_id', $audit->id)->pluck('code')->all();
        $this->assertNotContains('seo.missing_twitter_card', $codes);
        $f = Finding::withoutGlobalScopes()->where('audit_id', $audit->id)->where('code', 'marketing.no_analytics')->first();
        $this->assertSame('Título propio de la agencia', $f->title);
        $this->assertSame(3.0, $f->hours_min);
    }
}
