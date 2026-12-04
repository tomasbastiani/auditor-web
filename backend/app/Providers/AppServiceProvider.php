<?php

namespace App\Providers;

use App\Services\Ai\AiDriver;
use App\Services\Ai\AnthropicAiDriver;
use App\Services\Ai\FakeAiDriver;
use App\Services\Browser\BrowserWorker;
use App\Services\Browser\NodeBrowserWorker;
use App\Services\Checks\StreamTlsInspector;
use App\Services\Checks\TlsInspector;
use App\Services\Security\DnsResolver;
use App\Services\Security\SystemDnsResolver;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(DnsResolver::class, SystemDnsResolver::class);
        $this->app->bind(BrowserWorker::class, NodeBrowserWorker::class);
        $this->app->bind(TlsInspector::class, StreamTlsInspector::class);

        // IA: anthropic si se pide (o en auto, si hay API key y modelo); si no, fake
        $this->app->bind(AiDriver::class, function () {
            $driver = config('auditor.ai.driver');
            $cfg = config('auditor.ai.anthropic');
            $ready = ! empty($cfg['api_key']) && ! empty($cfg['model']);

            return in_array($driver, ['anthropic', 'auto'], true) && $ready
                ? new AnthropicAiDriver()
                : new FakeAiDriver();
        });
    }

    public function boot(): void
    {
        JsonResource::withoutWrapping();
    }
}
