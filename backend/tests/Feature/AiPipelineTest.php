<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Audit;
use App\Models\Finding;
use App\Models\Site;
use App\Models\User;
use App\Services\AgencyProvisioner;
use App\Services\Ai\AiDriver;
use App\Services\Ai\AiRequest;
use App\Services\Audit\AuditRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\ScriptedAiDriver;
use Tests\TestCase;

class AiPipelineTest extends TestCase
{
    use RefreshDatabase;

    private function runAudit(Agency $agency): Audit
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

    private function agency(): Agency
    {
        $agency = Agency::factory()->create(['hourly_rate' => 30]);
        app(AgencyProvisioner::class)->copyCatalog($agency);

        return $agency;
    }

    public function test_audit_with_fake_driver_completes_with_summary_and_no_ai_scores(): void
    {
        $audit = $this->runAudit($this->agency());

        $this->assertSame(Audit::STATUS_COMPLETED, $audit->status, (string) $audit->error_message);
        $this->assertSame('fake', $audit->ai_driver);
        $this->assertSame(0, (int) $audit->ai_tokens_in);
        $this->assertStringContainsString('panaderia-demo.test', $audit->executive_summary);
        $this->assertArrayNotHasKey('ux', $audit->scores);
        $this->assertSame(0, Finding::withoutGlobalScopes()->where('audit_id', $audit->id)->where('source', 'ai')->count());
    }

    public function test_audit_with_ai_stores_suggestions_rewrites_moves_and_usage(): void
    {
        $agency = $this->agency();
        $moved = null;
        $driver = new ScriptedAiDriver([
            'visual' => [[
                'ux_findings' => [
                    ['title' => 'El botón de pedido no se ve en mobile', 'explanation' => 'Se pierden pedidos.', 'fix' => 'Fijarlo abajo.', 'impact' => 4, 'effort' => 2, 'screenshot' => 'mobile', 'zone' => 'primer pantallazo'],
                    ['title' => 'Menú confuso', 'explanation' => 'Cuesta encontrar los productos.', 'fix' => 'Simplificar.', 'impact' => 2, 'effort' => 3, 'screenshot' => 'desktop', 'zone' => 'encabezado'],
                ],
                'content_findings' => [
                    ['title' => 'No se dice qué vende la panadería', 'explanation' => 'El mensaje no es claro.', 'fix' => 'Agregar una frase principal.', 'impact' => 3, 'effort' => 1, 'screenshot' => 'desktop', 'zone' => 'primer pantallazo'],
                ],
                'ux_score' => 60,
                'content_score' => 80,
                'ux_justification' => 'Navegación correcta, acciones poco visibles.',
                'content_justification' => 'Textos claros.',
            ]],
            'report' => [function (AiRequest $req) use (&$moved) {
                $top = $req->context['top'];
                $moved = $top[3]['id'];

                return [
                    'summary' => "El sitio obtuvo {$req->context['scores']['overall']} sobre 100. Hay que empezar por la velocidad.",
                    'rewrites' => [['finding_id' => $top[0]['id'], 'title' => 'Lo primero: que cargue rápido', 'business_explanation' => 'Si tarda, el cliente se va a otra panadería.']],
                    'reorder' => [['finding_id' => $moved, 'delta' => -2, 'reason' => 'Afecta directamente a las ventas.']],
                ];
            }],
        ]);
        $this->app->instance(AiDriver::class, $driver);

        $audit = $this->runAudit($agency);
        $this->assertSame(Audit::STATUS_COMPLETED, $audit->status, (string) $audit->error_message);

        // Sugerencias de UX y contenido: source=ai, is_suggestion, horas del catálogo genérico
        $ux = Finding::withoutGlobalScopes()->where('audit_id', $audit->id)->where('code', 'ux.ai_suggestion')->orderBy('id')->get();
        $this->assertCount(2, $ux);
        $this->assertSame('ai', $ux[0]->source);
        $this->assertTrue($ux[0]->is_suggestion);
        $this->assertSame(4, $ux[0]->impact);
        $this->assertSame([2.0, 6.0], [$ux[0]->hours_min, $ux[0]->hours_max]);
        $this->assertSame(60.0, $ux[0]->cost_min);
        $this->assertSame(['screenshot' => 'mobile', 'zone' => 'primer pantallazo'], $ux[0]->evidence);
        $this->assertSame(1, Finding::withoutGlobalScopes()->where('audit_id', $audit->id)->where('code', 'content.ai_suggestion')->count());

        // Puntajes de UX y contenido sumados al general
        $this->assertSame(60, $audit->scores['ux']);
        $this->assertSame(80, $audit->scores['content']);
        $this->assertStringContainsString("{$audit->scores['overall']} sobre 100", $audit->executive_summary);

        // Movimiento de prioridad aplicado: el 4º pasó al 2º
        $this->assertSame(2, Finding::withoutGlobalScopes()->find($moved)->priority_rank);

        // Uso registrado: 2 llamadas de 1000 / 200 tokens
        $this->assertSame('anthropic', $audit->ai_driver);
        $this->assertSame(2000, (int) $audit->ai_tokens_in);
        $this->assertSame(400, (int) $audit->ai_tokens_out);
        $this->assertEqualsWithDelta(0.016, $audit->ai_cost, 0.00001);
        $this->assertSame('modelo-de-prueba', $audit->ai_meta['model']);

        // El informe expone lo que hizo la IA
        $owner = User::factory()->create(['agency_id' => $agency->id, 'role' => 'owner']);
        $this->actingAsUser($owner);
        $res = $this->getJson("/api/v1/audits/{$audit->id}")->assertOk();
        $res->assertJsonPath('report.ai.used', true)
            ->assertJsonPath('report.ai.summary_by_ai', true)
            ->assertJsonPath('report.ai.reorder.0.finding_id', $moved)
            ->assertJsonPath('report.ai.ux_justification', 'Navegación correcta, acciones poco visibles.')
            ->assertJsonPath('report.top_table.0.title', 'Lo primero: que cargue rápido')
            ->assertJsonPath('report.top_table.0.ai_written', true)
            ->assertJsonPath('report.top_table.1.id', $moved);

        // Editar un hallazgo recalcula y el movimiento se mantiene
        $first = $res->json('report.top_table.0.id');
        $this->patchJson("/api/v1/findings/{$first}", ['hours_min' => 1, 'hours_max' => 2])->assertOk();
        $this->assertSame(2, Finding::withoutGlobalScopes()->find($moved)->priority_rank);
        $this->getJson("/api/v1/audits/{$audit->id}")->assertJsonPath('report.top_table.0.ai_written', false);
    }

    public function test_ai_failure_never_breaks_the_audit(): void
    {
        $this->app->instance(AiDriver::class, new ScriptedAiDriver(['visual' => [], 'report' => []]));
        $audit = $this->runAudit($this->agency());

        $this->assertSame(Audit::STATUS_COMPLETED, $audit->status);
        $this->assertNotEmpty($audit->executive_summary);
        $this->assertSame('fallback', $audit->ai_meta['tasks']['visual']['source']);
        $this->assertSame('fallback', $audit->ai_meta['tasks']['report']['source']);
        $this->assertCount(4, $audit->ai_meta['errors']);
    }
}
