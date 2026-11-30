<?php

namespace App\Providers;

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
    }

    public function boot(): void
    {
        JsonResource::withoutWrapping();
    }
}
