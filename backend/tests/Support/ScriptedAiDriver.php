<?php

namespace Tests\Support;

use App\Services\Ai\AiDriver;
use App\Services\Ai\AiException;
use App\Services\Ai\AiRequest;
use App\Services\Ai\AiResponse;
use Throwable;

/**
 * Driver de IA simulado para tests: devuelve, por tarea, las respuestas de una cola
 * (un array de datos, una excepción o un callable que recibe el AiRequest). Sin red.
 */
class ScriptedAiDriver implements AiDriver
{
    /** @var AiRequest[] */
    public array $requests = [];

    /** @param  array<string, array>  $queue  tarea => lista de respuestas */
    public function __construct(public array $queue = [], public int $tokensIn = 1000, public int $tokensOut = 200)
    {
    }

    public function name(): string
    {
        return 'anthropic';
    }

    public function run(AiRequest $request): AiResponse
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue[$request->task]);
        if ($next === null) {
            throw new AiException("Sin respuesta preparada para {$request->task}");
        }
        if (is_callable($next)) {
            $next = $next($request);
        }
        if ($next instanceof Throwable) {
            throw $next;
        }

        return new AiResponse($next, $this->tokensIn, $this->tokensOut, 'modelo-de-prueba');
    }
}
