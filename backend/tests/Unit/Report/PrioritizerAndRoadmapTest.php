<?php

namespace Tests\Unit\Report;

use App\Models\Finding;
use App\Models\RoadmapItem;
use App\Services\Report\Prioritizer;
use App\Services\Report\RoadmapBuilder;
use Illuminate\Support\Collection;
use Tests\TestCase;

class PrioritizerAndRoadmapTest extends TestCase
{
    private function f(int $id, int $impact, int $effort, string $severity, float $hoursMax = 1, string $status = 'open'): Finding
    {
        $f = new Finding(['impact' => $impact, 'effort' => $effort, 'severity' => $severity, 'hours_min' => $hoursMax / 2, 'hours_max' => $hoursMax, 'status' => $status]);
        $f->id = $id;

        return $f;
    }

    public function test_priority_score_formula_and_ranking(): void
    {
        $findings = new Collection([
            $this->f(1, 3, 2, 'medium'),   // 3*2/2 = 3
            $this->f(2, 5, 1, 'critical'), // 5*4/1 = 20
            $this->f(3, 4, 2, 'high'),     // 4*3/2 = 6
        ]);
        $ranked = (new Prioritizer())->apply($findings);

        $this->assertSame([2, 3, 1], $ranked->pluck('id')->all());
        $this->assertSame(20.0, $findings[1]->priority_score);
        $this->assertSame(1, $findings[1]->priority_rank);
        $this->assertSame(3, $findings[0]->priority_rank);
    }

    public function test_ties_prefer_higher_impact_and_dismissed_are_not_ranked(): void
    {
        $findings = new Collection([
            $this->f(1, 2, 1, 'high'),           // 2*3/1 = 6
            $this->f(2, 3, 1, 'medium'),         // 3*2/1 = 6, más impacto
            $this->f(3, 5, 1, 'critical', 1, 'dismissed'),
            $this->f(4, 1, 1, 'low', 1, 'accepted'),
        ]);
        $ranked = (new Prioritizer())->apply($findings);

        $this->assertSame([2, 1, 4], $ranked->pluck('id')->all());
        $this->assertNull($findings[2]->priority_rank);
        $this->assertGreaterThan(0, $findings[2]->priority_score);
    }

    public function test_severity_weights_come_from_config(): void
    {
        config(['auditor.severity_weights.low' => 100]);
        $findings = new Collection([$this->f(1, 5, 1, 'critical'), $this->f(2, 1, 1, 'low')]);
        $this->assertSame([2, 1], (new Prioritizer())->apply($findings)->pluck('id')->all());
    }

    public function test_roadmap_fills_weeks_up_to_capacity_in_priority_order(): void
    {
        $ranked = new Collection([$this->f(1, 1, 1, 'low', 4), $this->f(2, 1, 1, 'low', 5), $this->f(3, 1, 1, 'low', 3), $this->f(4, 1, 1, 'low', 1)]);
        $rows = (new RoadmapBuilder())->plan($ranked, 10);

        // 4+5 = 9 → semana 1; 3 no entra (12) → semana 2; 1 entra en la 2 (4)
        $this->assertSame([1 => 1, 2 => 1, 3 => 2, 4 => 2], array_column($rows, 'week_number', 'finding_id'));
        $this->assertSame([1, 2, 3, 4], array_column($rows, 'sort_order'));
    }

    public function test_oversized_finding_takes_a_whole_week(): void
    {
        $ranked = new Collection([$this->f(1, 1, 1, 'low', 2), $this->f(2, 1, 1, 'low', 15), $this->f(3, 1, 1, 'low', 2)]);
        $rows = (new RoadmapBuilder())->plan($ranked, 10);

        $this->assertSame([1 => 1, 2 => 2, 3 => 3], array_column($rows, 'week_number', 'finding_id'));
    }

    public function test_after_max_weeks_the_rest_goes_to_later(): void
    {
        config(['auditor.report.roadmap_max_weeks' => 2]);
        $ranked = new Collection(array_map(fn ($i) => $this->f($i, 1, 1, 'low', 10), range(1, 4)));
        $rows = (new RoadmapBuilder())->plan($ranked, 10);

        $this->assertSame([1 => 1, 2 => 2, 3 => RoadmapItem::LATER, 4 => RoadmapItem::LATER], array_column($rows, 'week_number', 'finding_id'));
    }
}
