<?php

namespace Tests\Unit;

use App\Services\Scoring\ScoreCalculator;
use Tests\TestCase;

class ScoreCalculatorTest extends TestCase
{
    public function test_overall_weighted_with_all_dimensions(): void
    {
        $s = ['performance' => 80, 'seo' => 60, 'accessibility' => 100, 'security' => 40, 'ux' => 70, 'content' => 50];
        // (80*25 + 60*25 + 100*20 + 40*15 + 70*10 + 50*5) / 100 = 70.5 → 71
        $this->assertSame(71, (new ScoreCalculator())->overall($s));
    }

    public function test_renormalizes_without_ai_dimensions(): void
    {
        $s = ['performance' => 80, 'seo' => 60, 'accessibility' => 100, 'security' => 40];
        // (2000 + 1500 + 2000 + 600) / 85 = 71.76 → 72
        $this->assertSame(72, (new ScoreCalculator())->overall($s));
    }

    public function test_renormalizes_without_lighthouse(): void
    {
        $s = ['performance' => null, 'seo' => 50, 'accessibility' => null, 'security' => 90];
        // (50*25 + 90*15) / 40 = 65
        $this->assertSame(65, (new ScoreCalculator())->overall($s));
        $this->assertSame(['overall' => 65, 'seo' => 50, 'security' => 90], (new ScoreCalculator())->withOverall($s));
    }

    public function test_weights_come_from_config(): void
    {
        config(['auditor.overall_weights' => ['performance' => 1, 'seo' => 0, 'accessibility' => 0, 'security' => 0, 'ux' => 0, 'content' => 0]]);
        $this->assertSame(33, (new ScoreCalculator())->overall(['performance' => 33, 'seo' => 100]));
    }

    public function test_no_scores_returns_null(): void
    {
        $this->assertNull((new ScoreCalculator())->overall([]));
    }
}
