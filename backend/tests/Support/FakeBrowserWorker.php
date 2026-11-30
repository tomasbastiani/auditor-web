<?php

namespace Tests\Support;

use App\Services\Browser\BrowserWorker;
use App\Services\Browser\WorkerException;

/**
 * Worker simulado: copia un fixture al directorio de salida o lanza un error.
 */
class FakeBrowserWorker implements BrowserWorker
{
    public array $calls = [];

    public function __construct(
        public string $fixtureDir,
        public ?WorkerException $throw = null,
        public ?WorkerException $throwPdf = null,
    ) {
    }

    public function audit(string $url, string $absoluteOutDir): array
    {
        $this->calls[] = $url;
        if ($this->throw) {
            throw $this->throw;
        }
        if (! is_dir($absoluteOutDir)) {
            mkdir($absoluteOutDir, 0775, true);
        }
        foreach (glob($this->fixtureDir.'/*') as $file) {
            copy($file, $absoluteOutDir.'/'.basename($file));
        }
        $result = json_decode((string) file_get_contents($this->fixtureDir.'/result.json'), true);
        $result['final_url'] = $url;

        return $result;
    }

    public function pdf(string $absoluteHtmlPath, string $absolutePdfPath, string $brand, string $color): void
    {
        if ($this->throwPdf) {
            throw $this->throwPdf;
        }
        file_put_contents($absolutePdfPath, "%PDF-1.4\n% fake\n");
    }
}
