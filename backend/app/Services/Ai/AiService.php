<?php

namespace App\Services\Ai;

use App\Services\Audit\AuditContext;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tareas de IA de una auditoría (ver SPEC 6.5). Cada respuesta se valida contra su esquema y
 * con reglas propias (rangos, cantidades, números que no estén en los datos, ids del top).
 * Si no valida: un reintento, y si vuelve a fallar se usa el resultado del driver fake y se registra el error.
 * Lleva la cuenta de tokens y costo de todas las llamadas (incluidas las fallidas).
 */
class AiService
{
    public const TASK_VISUAL = 'visual';

    public const TASK_REPORT = 'report';

    private array $ledger = [];

    public function __construct(
        private AiDriver $driver,
        private FakeAiDriver $fake,
        private JsonSchemaValidator $validator,
        private AiPrompts $prompts,
    ) {
        $this->begin();
    }

    public function driverName(): string
    {
        return $this->driver->name();
    }

    /** Reinicia el registro de uso (una vez por auditoría). */
    public function begin(): void
    {
        $this->ledger = ['tokens_in' => 0, 'tokens_out' => 0, 'model' => null, 'tasks' => [], 'errors' => []];
    }

    /** @return array{driver: string, tokens_in: int, tokens_out: int, cost: float, model: ?string, tasks: array, errors: array} */
    public function ledger(): array
    {
        $price = config('auditor.ai.price_per_million');
        $cost = $this->ledger['tokens_in'] / 1_000_000 * $price['input'] + $this->ledger['tokens_out'] / 1_000_000 * $price['output'];

        return ['driver' => $this->driver->name(), 'cost' => round($cost, 4)] + $this->ledger;
    }

    /**
     * Tarea 3: UX y contenido sobre las capturas y el texto visible.
     *
     * @return array{ux: array, content: array, ux_score: ?int, content_score: ?int, ux_justification: string, content_justification: string}
     */
    public function visual(AuditContext $ctx): array
    {
        $request = new AiRequest(self::TASK_VISUAL, $this->prompts->visualSystem(), $this->prompts->visualContent($ctx), $this->prompts->visualSchema());

        return $this->execute($request, fn (array $data) => $this->checkVisual($data));
    }

    /**
     * Tareas 1, 2 y 4: resumen ejecutivo, redacción del top y reordenamiento acotado.
     *
     * @param  array{domain: string, url: string, scores: array, top: array<int, array>}  $data  top: hallazgos en orden de prioridad
     * @return array{summary: string, rewrites: array<int, array{title: string, business_explanation: string}>, reorder: array}
     */
    public function report(array $data): array
    {
        $request = new AiRequest(self::TASK_REPORT, $this->prompts->reportSystem(), $this->prompts->reportContent($data), $this->prompts->reportSchema(), $data);

        return $this->execute($request, fn (array $res) => $this->checkReport($res, $data));
    }

    private function execute(AiRequest $request, callable $check): array
    {
        $attempts = $this->driver instanceof FakeAiDriver ? 1 : 1 + (int) config('auditor.ai.retries', 1);

        for ($i = 1; $i <= $attempts; $i++) {
            try {
                $res = $this->driver->run($request);
                $this->count($res->tokensIn, $res->tokensOut);
                $this->ledger['model'] = $res->model ?? $this->ledger['model'];

                $errors = $this->validator->errors($res->data, $request->schema);
                if ($errors) {
                    throw new AiException('La respuesta no cumple el esquema: '.implode('; ', array_slice($errors, 0, 5)));
                }
                $result = $check($res->data);
                $this->ledger['tasks'][$request->task] = ['source' => $this->driver->name(), 'attempts' => $i];

                return $result;
            } catch (AiException $e) {
                $this->count($e->tokensIn, $e->tokensOut);
                $this->fail($request->task, $i, $e->getMessage());
            } catch (Throwable $e) {
                $this->fail($request->task, $i, 'Error inesperado ('.class_basename($e).').');
            }
        }

        // Respaldo: el resultado del driver fake siempre es válido
        $this->ledger['tasks'][$request->task] = ['source' => 'fallback', 'attempts' => $attempts];

        return $check($this->fake->run($request)->data);
    }

    private function count(int $in, int $out): void
    {
        $this->ledger['tokens_in'] += $in;
        $this->ledger['tokens_out'] += $out;
    }

    private function fail(string $task, int $attempt, string $message): void
    {
        $this->ledger['errors'][] = ['task' => $task, 'attempt' => $attempt, 'message' => mb_substr($message, 0, 300)];
        Log::warning('Respuesta de IA descartada', ['task' => $task, 'attempt' => $attempt, 'driver' => $this->driver->name(), 'message' => mb_substr($message, 0, 300)]);
    }

    // ─────────────── Validaciones propias (lo que el esquema no puede expresar) ───────────────

    private function checkVisual(array $data): array
    {
        $out = ['ux' => [], 'content' => []];
        foreach (['ux' => 'max_ux_findings', 'content' => 'max_content_findings'] as $dim => $maxKey) {
            $max = (int) config("auditor.ai.{$maxKey}");
            foreach ($data["{$dim}_findings"] as $f) {
                if (count($out[$dim]) >= $max) {
                    break;
                }
                if (! $this->inRange($f['impact'], 1, 5) || ! $this->inRange($f['effort'], 1, 5) || trim($f['title']) === '') {
                    continue;
                }
                $out[$dim][] = [
                    'title' => $this->clip($f['title'], 'title'),
                    'explanation' => $this->clip($f['explanation'], 'explanation'),
                    'fix' => $this->clip($f['fix'], 'fix'),
                    'impact' => $f['impact'],
                    'effort' => $f['effort'],
                    'screenshot' => $f['screenshot'],
                    'zone' => $this->clip($f['zone'], 'zone'),
                ];
            }
        }

        foreach (['ux_score', 'content_score'] as $key) {
            if ($data[$key] !== null && ! $this->inRange($data[$key], 0, 100)) {
                throw new AiException("{$key} fuera de rango (0 a 100).");
            }
            $out[$key] = $data[$key];
        }
        $out['ux_justification'] = $this->clip($data['ux_justification'], 'justification');
        $out['content_justification'] = $this->clip($data['content_justification'], 'justification');

        return $out;
    }

    private function checkReport(array $res, array $data): array
    {
        $summary = trim($res['summary']);
        $maxWords = (int) config('auditor.ai.summary_max_words');
        $words = $summary === '' ? 0 : count(preg_split('/\s+/u', $summary));
        if ($words === 0 || $words > $maxWords) {
            throw new AiException("El resumen tiene {$words} palabras (máximo {$maxWords}).");
        }
        $unknown = $this->unknownNumbers($summary, $data);
        if ($unknown) {
            throw new AiException('El resumen menciona números que no están en los datos: '.implode(', ', array_slice($unknown, 0, 5)).'.');
        }

        $top = [];
        foreach ($data['top'] as $i => $f) {
            $top[$f['id']] = ['finding' => $f, 'rank' => $i + 1];
        }

        // Redacción: solo ids del top, sin números nuevos; lo inválido se ignora y queda el texto original
        $rewrites = [];
        foreach ($res['rewrites'] as $r) {
            $id = $r['finding_id'];
            $title = trim($r['title']);
            $text = trim($r['business_explanation']);
            if (! isset($top[$id]) || isset($rewrites[$id]) || $title === '' || $text === '') {
                continue;
            }
            if ($this->unknownNumbers($title.' '.$text, $top[$id]['finding'])) {
                continue;
            }
            $rewrites[$id] = ['title' => $this->clip($title, 'title'), 'business_explanation' => $this->clip($text, 'explanation')];
        }

        // Reordenamiento acotado: ids del top, hasta N posiciones, dentro de la lista y uno por hallazgo
        $maxShift = (int) config('auditor.ai.max_reorder_positions');
        $moves = [];
        foreach ($res['reorder'] as $m) {
            $id = $m['finding_id'];
            $delta = $m['delta'];
            if (! isset($top[$id]) || isset($moves[$id]) || $delta === 0 || abs($delta) > $maxShift || trim($m['reason']) === '') {
                continue;
            }
            $target = $top[$id]['rank'] + $delta;
            if ($target < 1 || $target > count($top)) {
                continue;
            }
            $moves[$id] = ['finding_id' => $id, 'delta' => $delta, 'reason' => $this->clip(trim($m['reason']), 'reason')];
        }

        return ['summary' => $summary, 'rewrites' => $rewrites, 'reorder' => array_values($moves)];
    }

    /** Números del texto que no aparecen en los datos de origen. */
    public function unknownNumbers(string $text, array $source): array
    {
        $allowed = ['100' => true];
        array_walk_recursive($source, function ($v) use (&$allowed) {
            if (is_int($v) || is_float($v)) {
                $allowed[$this->normalizeNumber((string) $v)] = true;
            } elseif (is_string($v)) {
                foreach ($this->numbersIn($v) as $n) {
                    $allowed[$n] = true;
                }
            }
        });

        return array_values(array_unique(array_filter($this->numbersIn($text), fn ($n) => ! isset($allowed[$n]))));
    }

    private function numbersIn(string $text): array
    {
        preg_match_all('/\d+(?:[.,]\d+)?/u', $text, $m);

        return array_map(fn ($n) => $this->normalizeNumber($n), $m[0]);
    }

    private function normalizeNumber(string $n): string
    {
        $n = str_replace(',', '.', $n);

        return str_contains($n, '.') ? rtrim(rtrim($n, '0'), '.') : (ltrim($n, '0') ?: '0');
    }

    private function inRange(mixed $v, int $min, int $max): bool
    {
        return is_int($v) && $v >= $min && $v <= $max;
    }

    private function clip(string $text, string $kind): string
    {
        return mb_substr(trim($text), 0, (int) config("auditor.ai.text_max_chars.{$kind}", 500));
    }
}
