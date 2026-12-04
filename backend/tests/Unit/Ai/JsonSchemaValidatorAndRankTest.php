<?php

namespace Tests\Unit\Ai;

use App\Services\Ai\AiPrompts;
use App\Services\Ai\JsonSchemaValidator;
use App\Services\Report\RankAdjuster;
use Tests\TestCase;

class JsonSchemaValidatorAndRankTest extends TestCase
{
    public function test_validator_accepts_valid_report_and_rejects_invalid_ones(): void
    {
        $v = new JsonSchemaValidator();
        $schema = (new AiPrompts())->reportSchema();

        $ok = ['summary' => 'Hola', 'rewrites' => [['finding_id' => 1, 'title' => 't', 'business_explanation' => 'e']], 'reorder' => []];
        $this->assertSame([], $v->errors($ok, $schema));

        $this->assertNotEmpty($v->errors(['summary' => 'Hola', 'rewrites' => []], $schema), 'falta reorder');
        $this->assertNotEmpty($v->errors($ok + ['extra' => 1], $schema), 'propiedad no permitida');
        $bad = $ok;
        $bad['rewrites'][0]['finding_id'] = '1';
        $this->assertNotEmpty($v->errors($bad, $schema), 'tipo incorrecto');
        $this->assertNotEmpty($v->errors('texto', $schema));
    }

    public function test_validator_handles_any_of_null_and_enums(): void
    {
        $v = new JsonSchemaValidator();
        $schema = (new AiPrompts())->visualSchema();
        $data = [
            'ux_findings' => [['title' => 't', 'explanation' => 'e', 'fix' => 'f', 'impact' => 3, 'effort' => 2, 'screenshot' => 'mobile', 'zone' => 'z']],
            'content_findings' => [],
            'ux_score' => 70,
            'content_score' => null,
            'ux_justification' => 'j',
            'content_justification' => '',
        ];
        $this->assertSame([], $v->errors($data, $schema));

        $data['ux_findings'][0]['screenshot'] = 'tablet';
        $this->assertNotEmpty($v->errors($data, $schema));
        $data['ux_findings'][0]['screenshot'] = 'desktop';
        $data['content_score'] = 'alto';
        $this->assertNotEmpty($v->errors($data, $schema));
    }

    private function ranked(int $n): \Illuminate\Support\Collection
    {
        return collect(range(1, $n))->map(fn ($i) => (object) ['id' => $i * 10, 'priority_rank' => $i]);
    }

    public function test_rank_adjuster_applies_only_valid_moves(): void
    {
        $adjusted = app(RankAdjuster::class)->apply($this->ranked(12), [
            ['finding_id' => 50, 'delta' => -3],  // 5º → 2º
            ['finding_id' => 10, 'delta' => -1],  // no puede subir más allá del primero
            ['finding_id' => 120, 'delta' => -2], // fuera del top 10
            ['finding_id' => 30, 'delta' => 4],   // más de 3 posiciones
            ['finding_id' => 50, 'delta' => 1],   // segundo movimiento del mismo hallazgo
            ['finding_id' => 999, 'delta' => 1],  // no existe
        ]);

        $this->assertSame([10, 50, 20, 30, 40, 60], $adjusted->take(6)->pluck('id')->all());
        $this->assertSame(range(1, 12), $adjusted->pluck('priority_rank')->all());
    }

    public function test_rank_adjuster_does_not_push_outside_the_top(): void
    {
        $adjusted = app(RankAdjuster::class)->apply($this->ranked(12), [['finding_id' => 90, 'delta' => 2]]);
        $this->assertSame(range(10, 120, 10), $adjusted->pluck('id')->all());

        $small = app(RankAdjuster::class)->apply($this->ranked(4), [['finding_id' => 30, 'delta' => 1]]);
        $this->assertSame([10, 20, 40, 30], $small->pluck('id')->all());
    }
}
