<?php

namespace App\Services\Ai;

/** Una tarea para la IA: instrucciones, contenido (texto e imágenes), esquema de respuesta y los datos de origen. */
class AiRequest
{
    /**
     * @param  string  $task  'visual' (UX y contenido) o 'report' (resumen, redacción y reordenamiento)
     * @param  array<int, array>  $content  bloques de contenido de la Messages API
     * @param  array  $schema  JSON Schema de la respuesta
     * @param  array  $context  datos estructurados de origen (los usa el driver fake)
     */
    public function __construct(
        public string $task,
        public string $system,
        public array $content,
        public array $schema,
        public array $context = [],
    ) {
    }
}
