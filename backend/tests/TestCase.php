<?php

namespace Tests;

use App\Models\User;
use App\Services\Browser\BrowserWorker;
use App\Services\Checks\TlsInspector;
use App\Services\Security\DnsResolver;
use App\Support\CurrentAgency;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\FakeBrowserWorker;
use Tests\Support\FakeDnsResolver;
use Tests\Support\FakeTlsInspector;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected FakeDnsResolver $dns;

    protected FakeBrowserWorker $worker;

    protected function setUp(): void
    {
        parent::setUp();

        // Sin red: DNS, TLS, navegador y HTTP simulados
        $this->dns = new FakeDnsResolver(['*' => ['93.184.216.34']]);
        $this->app->instance(DnsResolver::class, $this->dns);
        $this->app->instance(TlsInspector::class, new FakeTlsInspector());
        $this->worker = new FakeBrowserWorker(self::fixture('worker/basic'));
        $this->app->instance(BrowserWorker::class, $this->worker);
        Http::preventStrayRequests();
        Storage::fake(config('auditor.disk'));
        CurrentAgency::clear();
    }

    protected function tearDown(): void
    {
        CurrentAgency::clear();
        parent::tearDown();
    }

    public static function fixture(string $path): string
    {
        return __DIR__.'/Fixtures/'.$path;
    }

    protected function actingAsUser(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }
}
