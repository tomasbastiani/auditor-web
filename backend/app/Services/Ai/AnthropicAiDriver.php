<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * API de Claude (Messages API) por HTTP con el cliente de Laravel.
 * La respuesta se pide restringida a un JSON Schema (structured outputs) y se valida igual en AiService.
 */
class AnthropicAiDriver implements AiDriver
{
    public function name(): string
    {
        return 'anthropic';
    }

    public function run(AiRequest $request): AiResponse
    {
        $cfg = config('auditor.ai.anthropic');

        $body = [
            'model' => $cfg['model'],
            'max_tokens' => $cfg['max_tokens'],
            'system' => $request->system,
            'messages' => [['role' => 'user', 'content' => $request->content]],
            'output_config' => [
                'effort' => $cfg['effort'],
                'format' => ['type' => 'json_schema', 'schema' => $request->schema],
            ],
        ];
        $headers = [
            'x-api-key' => $cfg['api_key'],
            'anthropic-version' => $cfg['api_version'],
        ];
        // Si el modelo rechaza la tarea, la API la reintenta en el modelo que recomienda Anthropic
        if ($cfg['fallbacks']) {
            $body['fallbacks'] = $cfg['fallbacks'];
            $headers['anthropic-beta'] = $cfg['fallbacks_beta'];
        }

        try {
            $res = Http::withHeaders($headers)
                ->acceptJson()
                ->timeout($cfg['timeout'])
                ->post(rtrim($cfg['base_url'], '/').'/v1/messages', $body);
        } catch (ConnectionException) {
            throw new AiException('No se pudo conectar con el proveedor de IA.');
        }

        if (! $res->successful()) {
            $type = $res->json('error.type') ?? 'http_'.$res->status();
            throw new AiException("El proveedor de IA respondió con error ({$type}).");
        }

        $in = (int) $res->json('usage.input_tokens', 0)
            + (int) $res->json('usage.cache_creation_input_tokens', 0)
            + (int) $res->json('usage.cache_read_input_tokens', 0);
        $out = (int) $res->json('usage.output_tokens', 0);
        $stop = $res->json('stop_reason');

        if ($stop === 'refusal') {
            throw AiException::withUsage('El modelo rechazó la tarea ('.($res->json('stop_details.category') ?? 'sin categoría').').', $in, $out);
        }
        if ($stop === 'max_tokens') {
            throw AiException::withUsage('La respuesta de la IA quedó cortada (límite de tokens).', $in, $out);
        }

        // Se leen los bloques por tipo: puede haber bloques de razonamiento antes del texto
        $text = collect($res->json('content', []))->where('type', 'text')->pluck('text')->implode('');
        $data = json_decode($text, true);
        if (! is_array($data)) {
            throw AiException::withUsage('La IA devolvió una respuesta que no es JSON.', $in, $out);
        }

        return new AiResponse($data, $in, $out, $res->json('model'));
    }
}
