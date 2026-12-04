<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Audit;
use App\Models\Finding;
use App\Models\RoadmapItem;
use App\Models\Site;
use App\Models\User;
use App\Services\Report\ReportPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $owner;

    private User $member;

    private Audit $audit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency = Agency::factory()->create(['hourly_rate' => 40, 'weekly_capacity_hours' => 10, 'currency' => 'USD']);
        $this->owner = User::factory()->owner()->create(['agency_id' => $this->agency->id]);
        $this->member = User::factory()->create(['agency_id' => $this->agency->id]);
        $site = Site::factory()->create(['agency_id' => $this->agency->id]);
        $this->audit = Audit::factory()->completed()->create(['site_id' => $site->id]);

        // A: 5*4/1 = 20 · B: 4*3/2 = 6 · C: 3*2/3 = 2
        $this->finding('perf.unoptimized_images', 'performance', 5, 1, 'critical', 3, 8);
        $this->finding('seo.missing_meta_description', 'seo', 4, 2, 'high', 0.5, 1);
        $this->finding('security.missing_hsts', 'security', 3, 3, 'medium', 2, 4);
        app(ReportPlanner::class)->recalculate($this->audit);
    }

    private function finding(string $code, string $dim, int $impact, int $effort, string $sev, float $min, float $max): Finding
    {
        return Finding::factory()->create([
            'audit_id' => $this->audit->id, 'code' => $code, 'dimension' => $dim, 'title' => $code,
            'impact' => $impact, 'effort' => $effort, 'severity' => $sev, 'hours_min' => $min, 'hours_max' => $max,
        ]);
    }

    private function byCode(string $code): Finding
    {
        return Finding::withoutGlobalScopes()->where('code', $code)->firstOrFail();
    }

    public function test_planner_ranks_costs_and_builds_roadmap(): void
    {
        $this->assertSame(1, $this->byCode('perf.unoptimized_images')->priority_rank);
        $this->assertSame(2, $this->byCode('seo.missing_meta_description')->priority_rank);
        $this->assertSame(3, $this->byCode('security.missing_hsts')->priority_rank);

        $img = $this->byCode('perf.unoptimized_images');
        $this->assertSame(120.0, $img->cost_min);
        $this->assertSame(320.0, $img->cost_max);

        // 8 + 1 = 9 en la semana 1; 4 no entra → semana 2
        $weeks = RoadmapItem::where('audit_id', $this->audit->id)->orderBy('sort_order')->pluck('week_number')->all();
        $this->assertSame([1, 1, 2], $weeks);
    }

    public function test_audit_detail_includes_report(): void
    {
        $this->actingAsUser($this->member);
        $res = $this->getJson('/api/v1/audits/'.$this->audit->id)->assertOk();

        $res->assertJsonPath('report.top_first.0.code', 'perf.unoptimized_images');
        $res->assertJsonCount(3, 'report.top_table');
        $res->assertJsonPath('report.roadmap.0.label', 'Semana 1');
        $res->assertJsonPath('report.roadmap.0.hours', 9);
        $res->assertJsonPath('report.totals.cost_min', 120 + 20 + 80);
        $res->assertJsonPath('report.agency.currency', 'USD');
        $this->assertStringContainsString('Auditoría automatizada y pasiva', $res->json('report.disclaimer'));
        $this->assertSame(['performance', 'seo', 'security'], array_keys($res->json('report.findings_by_dimension')));
    }

    public function test_queued_audit_has_no_report(): void
    {
        $this->actingAsUser($this->member);
        $queued = Audit::factory()->create(['site_id' => $this->audit->site_id]);
        $this->getJson('/api/v1/audits/'.$queued->id)->assertOk()->assertJsonMissingPath('report');
    }

    public function test_dismissing_a_finding_recalculates_ranking_and_roadmap(): void
    {
        $this->actingAsUser($this->member);
        $img = $this->byCode('perf.unoptimized_images');

        $res = $this->patchJson('/api/v1/findings/'.$img->id, ['status' => 'dismissed'])->assertOk();

        $res->assertJsonPath('report.top_first.0.code', 'seo.missing_meta_description');
        $res->assertJsonCount(2, 'report.top_table');
        $this->assertNull($img->fresh()->priority_rank);
        $this->assertSame($this->member->id, $img->fresh()->edited_by);
        // 1 + 4 = 5 entran juntos en la semana 1
        $this->assertSame([1, 1], RoadmapItem::where('audit_id', $this->audit->id)->pluck('week_number')->all());
        // El descartado sigue visible en la vista interna, para poder restaurarlo
        $this->assertCount(1, $res->json('report.findings_by_dimension.performance'));

        $this->patchJson('/api/v1/findings/'.$img->id, ['status' => 'open'])->assertOk()
            ->assertJsonPath('report.top_first.0.code', 'perf.unoptimized_images');
    }

    public function test_editing_hours_recalculates_costs_and_validates_range(): void
    {
        $this->actingAsUser($this->member);
        $seo = $this->byCode('seo.missing_meta_description');

        $this->patchJson('/api/v1/findings/'.$seo->id, ['hours_min' => 2, 'hours_max' => 3, 'title' => 'Nuevo título'])->assertOk();
        $seo->refresh();
        $this->assertSame(80.0, $seo->cost_min);
        $this->assertSame(120.0, $seo->cost_max);
        $this->assertSame('Nuevo título', $seo->title);

        $this->patchJson('/api/v1/findings/'.$seo->id, ['hours_max' => 1])->assertStatus(422)->assertJsonValidationErrors('hours_max');
        $this->patchJson('/api/v1/findings/'.$seo->id, ['status' => 'borrado'])->assertStatus(422);
        $this->patchJson('/api/v1/findings/'.$seo->id, ['title' => ''])->assertStatus(422);
    }

    public function test_changing_hourly_rate_recalculates_costs(): void
    {
        $this->actingAsUser($this->owner);
        $this->putJson('/api/v1/agency', ['hourly_rate' => 100])->assertOk()->assertJsonPath('hourly_rate', 100);

        $img = $this->byCode('perf.unoptimized_images');
        $this->assertSame(300.0, $img->cost_min);
        $this->assertSame(800.0, $img->cost_max);
    }

    public function test_changing_capacity_rebuilds_roadmap(): void
    {
        $this->actingAsUser($this->owner);
        $this->putJson('/api/v1/agency', ['weekly_capacity_hours' => 20])->assertOk();

        $this->assertSame([1, 1, 1], RoadmapItem::where('audit_id', $this->audit->id)->pluck('week_number')->all());
    }

    public function test_user_cannot_edit_findings_of_another_agency(): void
    {
        $other = User::factory()->create();
        $this->actingAsUser($other);
        $img = $this->byCode('perf.unoptimized_images');

        $this->patchJson('/api/v1/findings/'.$img->id, ['status' => 'dismissed'])->assertNotFound();
        $this->getJson('/api/v1/audits/'.$this->audit->id)->assertNotFound();
        $this->assertSame('open', $img->fresh()->status);
    }
}
