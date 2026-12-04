<?php

namespace App\Services\Ai;

/**
 * Proveedor de IA. Recibe una tarea con su esquema JSON y devuelve la respuesta parseada.
 * Implementaciones: FakeAiDriver (reglas, sin red) y AnthropicAiDriver (API de Claude).
 */
interface AiDriver
{
    public function name(): string;

    /** @throws AiException si la llamada falla o la respuesta no es JSON */
    public function run(AiRequest $request): AiResponse;
}
