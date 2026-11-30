<?php

namespace App\Services\Browser;

interface BrowserWorker
{
    /**
     * Ejecuta la auditoría de navegador (render, capturas, Lighthouse) y escribe
     * los archivos en $absoluteOutDir. Devuelve el contenido de result.json.
     *
     * @throws WorkerException
     */
    public function audit(string $url, string $absoluteOutDir): array;

    /**
     * Convierte un HTML local en PDF.
     *
     * @throws WorkerException
     */
    public function pdf(string $absoluteHtmlPath, string $absolutePdfPath, string $brand, string $color): void;
}
