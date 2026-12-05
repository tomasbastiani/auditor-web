<?php

namespace Database\Seeders;

use App\Models\Agency;
use App\Models\Audit;
use App\Models\AuditScreenshot;
use App\Models\Report;
use App\Models\Site;
use App\Models\User;
use App\Services\Ai\AiDriver;
use App\Services\Ai\FakeAiDriver;
use App\Services\Audit\AuditContext;
use App\Services\Audit\AuditProcessor;
use App\Services\Report\ReportService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Auditorías de demo (SPEC 12): se arman con el fixture de `database/demo/bad` y pasan por el
 * mismo pipeline que una auditoría real (analizadores, puntajes, priorización y la IA simulada),
 * sin abrir Chrome ni salir a internet. Cada "nivel" corrige algunos problemas del fixture para
 * que el historial de cada sitio muestre una evolución.
 */
class DemoAuditsSeeder
{
    private string $fixtureDir;

    public function __construct()
    {
        $this->fixtureDir = database_path('demo/bad');
    }

    /** @param  Site[]  $sites */
    public function seed(Agency $pixel, User $owner, User $member, array $sites, Agency $other, Site $otherSite): void
    {
        // Los datos de demo siempre se redactan con el driver fake, aunque haya una API key cargada
        app()->instance(AiDriver::class, new FakeAiDriver());
        $processor = app(AuditProcessor::class);

        // [sitio, nivel de mejora, días atrás, quién la pidió]
        $plan = [
            [$sites[0], 0, 62, $owner],
            [$sites[0], 1, 30, $member],
            [$sites[0], 3, 2, $owner],
            [$sites[1], 0, 40, $owner],
            [$sites[1], 1, 5, $member],
            [$sites[2], 1, 20, $owner],
            [$sites[2], 2, 1, $owner],
        ];
        $latest = [];
        foreach ($plan as [$site, $level, $daysAgo, $user]) {
            $latest[$site->id] = $this->completed($processor, $site, $user, $level, Carbon::now()->subDays($daysAgo));
        }

        // Una auditoría fallida (el sitio no respondía)
        $this->failed($sites[1], $member, Carbon::now()->subDays(3)->addHours(2));

        // Un link público activo, con algunas visitas
        $shared = $latest[$sites[0]->id];
        $report = app(ReportService::class)->share($shared, Carbon::now()->addDays(30), true, false, $owner->id);
        Report::withoutGlobalScopes()->whereKey($report->id)->update(['view_count' => 7]);

        // La otra agencia tiene su propia auditoría (no debe verse desde Estudio Pixel)
        $otherOwner = User::where('agency_id', $other->id)->firstOrFail();
        $this->completed($processor, $otherSite, $otherOwner, 1, Carbon::now()->subDays(4));
    }

    private function completed(AuditProcessor $processor, Site $site, User $user, int $level, Carbon $at): Audit
    {
        $url = $site->start_url;
        $audit = Audit::withoutGlobalScopes()->create([
            'agency_id' => $site->agency_id,
            'site_id' => $site->id,
            'requested_by' => $user->id,
            'url' => $url,
            'status' => Audit::STATUS_RUNNING,
        ]);

        $disk = Storage::disk(config('auditor.disk'));
        $dir = $audit->storageDir();
        $disk->deleteDirectory($dir);
        $disk->makeDirectory($dir);
        $abs = $disk->path($dir);
        foreach (['desktop.png', 'mobile.png'] as $file) {
            copy($this->fixtureDir.'/'.$file, $abs.'/'.$file);
        }

        $host = (string) parse_url($url, PHP_URL_HOST);
        $html = $this->html($level, $site);
        $lighthouse = $this->lighthouse($level);
        $browser = $this->browser($url, $host, $lighthouse, $level);
        $domain = $this->domainChecks($host, $level, $at);

        file_put_contents($abs.'/page.html', $html);
        file_put_contents($abs.'/lighthouse.json', json_encode($lighthouse));
        file_put_contents($abs.'/result.json', json_encode($browser, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        file_put_contents($abs.'/checks.json', json_encode($domain, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        foreach ($browser['screenshots'] as $shot) {
            AuditScreenshot::create([
                'audit_id' => $audit->id,
                'device' => $shot['device'],
                'path' => $dir.'/'.$shot['path'],
                'width' => $shot['width'],
                'height' => $shot['height'],
            ]);
        }

        $processor->process(new AuditContext($audit, $browser, $html, $lighthouse, $domain, $abs));

        $duration = 38000 + $level * 1500;
        $audit->forceFill([
            'status' => Audit::STATUS_COMPLETED,
            'progress_step' => null,
            'started_at' => $at,
            'finished_at' => $at->copy()->addMilliseconds($duration),
            'duration_ms' => $duration,
            'raw_path' => $dir,
            'created_at' => $at,
            'updated_at' => $at,
        ])->save();
        $audit->findings()->withoutGlobalScopes()->update(['created_at' => $at, 'updated_at' => $at]);

        return $audit;
    }

    private function failed(Site $site, User $user, Carbon $at): void
    {
        Audit::withoutGlobalScopes()->create([
            'agency_id' => $site->agency_id,
            'site_id' => $site->id,
            'requested_by' => $user->id,
            'url' => $site->start_url,
            'status' => Audit::STATUS_RUNNING,
        ])->forceFill([
            'status' => Audit::STATUS_FAILED,
            'error_message' => 'El sitio no respondió en '.(int) config('auditor.security.http_timeout').' segundos.',
            'started_at' => $at,
            'finished_at' => $at->copy()->addSeconds((int) config('auditor.security.http_timeout')),
            'created_at' => $at,
            'updated_at' => $at,
        ])->save();
    }

    /** HTML del fixture, con los arreglos de cada nivel. */
    private function html(int $level, Site $site): string
    {
        $html = (string) file_get_contents($this->fixtureDir.'/page.html');
        $name = $site->prospect?->company ?? $site->label ?? $site->domain;
        $html = str_replace('Panadería Demo', e($name), $html);
        if ($level >= 1) {
            $html = str_replace(
                '<title>Hola</title>',
                '<title>'.e($name).' | Productos y contacto</title>'
                .'<meta name="description" content="'.e($name).': conocé nuestros productos, ofertas y cómo contactarnos. Atención por WhatsApp y envíos.">',
                $html
            );
            $html = str_replace('<img src="/img/hero.jpg" style="width:300px">', '<img src="/img/hero.jpg" alt="Nuestro local" style="width:300px">', $html);
        }
        if ($level >= 2) {
            $html = str_replace('<h1>Nuestros productos</h1>', '<h2>Nuestros productos</h2>', $html);
            $html = str_replace('<h4>Ofertas</h4>', '<h3>Ofertas</h3>', $html);
            $html = str_replace('color:#bbb', 'color:#333', $html);
            $html = str_replace(['<img src="/img/hero.jpg?b=2"', '<img src="/img/hero.jpg?c=3"'], ['<img alt="Productos" src="/img/hero.jpg?b=2"', '<img alt="Contacto" src="/img/hero.jpg?c=3"'], $html);
        }

        return $html;
    }

    /** Lighthouse del fixture con puntajes y LCP que mejoran según el nivel. */
    private function lighthouse(int $level): array
    {
        $lh = json_decode((string) file_get_contents($this->fixtureDir.'/lighthouse.json'), true);
        $byLevel = [
            0 => ['performance' => 0.68, 'accessibility' => 0.41, 'seo' => 0.75, 'lcp' => 5400, 'lcp_score' => 0.1],
            1 => ['performance' => 0.79, 'accessibility' => 0.63, 'seo' => 0.9, 'lcp' => 3600, 'lcp_score' => 0.45],
            2 => ['performance' => 0.92, 'accessibility' => 0.88, 'seo' => 1.0, 'lcp' => 2100, 'lcp_score' => 0.9],
            3 => ['performance' => 0.97, 'accessibility' => 0.96, 'seo' => 1.0, 'lcp' => 1800, 'lcp_score' => 0.96],
        ][$level];
        foreach (['performance', 'accessibility', 'seo'] as $cat) {
            $lh['categories'][$cat]['score'] = $byLevel[$cat];
        }
        if (isset($lh['audits']['largest-contentful-paint'])) {
            $lh['audits']['largest-contentful-paint']['numericValue'] = $byLevel['lcp'];
            $lh['audits']['largest-contentful-paint']['score'] = $byLevel['lcp_score'];
            $lh['audits']['largest-contentful-paint']['displayValue'] = number_format($byLevel['lcp'] / 1000, 1).' s';
        }

        return $lh;
    }

    private function browser(string $url, string $host, array $lighthouse, int $level): array
    {
        $browser = json_decode((string) file_get_contents($this->fixtureDir.'/result.json'), true);
        $json = json_encode($browser, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $browser = json_decode(str_replace('panaderia-demo.test', $host, $json), true);
        $browser['requested_url'] = $url;
        $browser['final_url'] = $url;
        if ($level >= 3) {
            // Nivel 3: el servidor ya no muestra versiones y manda los headers de seguridad
            unset($browser['headers']['x-powered-by']);
            $browser['headers']['server'] = 'Apache';
            $browser['headers']['set-cookie'] = 'sessid=abc123; Path=/; Secure; HttpOnly; SameSite=Lax';
            $browser['headers'] += [
                'strict-transport-security' => 'max-age=31536000',
                'content-security-policy' => "default-src 'self'",
                'x-content-type-options' => 'nosniff',
                'x-frame-options' => 'SAMEORIGIN',
                'referrer-policy' => 'strict-origin-when-cross-origin',
            ];
            $browser['cookies'] = array_map(fn ($c) => ['secure' => true, 'httpOnly' => true] + $c, $browser['cookies'] ?? []);
        }
        foreach ($lighthouse['categories'] as $key => $cat) {
            $browser['lighthouse']['categories'][$key] = (int) round(($cat['score'] ?? 0) * 100);
        }

        return $browser;
    }

    /** Chequeos de dominio simulados (los reales consultan DNS, TLS y robots en internet). */
    private function domainChecks(string $host, int $level, Carbon $at): array
    {
        return [
            'host' => $host,
            'scheme' => 'https',
            'robots' => ['exists' => $level >= 1, 'blocks_all' => false, 'sitemaps' => $level >= 2 ? ["https://{$host}/sitemap.xml"] : [], 'status' => $level >= 1 ? 200 : 404],
            'sitemap' => ['exists' => $level >= 2, 'url' => $level >= 2 ? "https://{$host}/sitemap.xml" : null, 'source' => $level >= 2 ? 'robots' : null],
            'tls' => [
                'valid' => true,
                'valid_to' => $at->copy()->addDays($level >= 1 ? 80 : 12)->toIso8601String(),
                'days_left' => $level >= 1 ? 80 : 12,
                'issuer' => "Let's Encrypt",
                'error' => null,
            ],
            'https_redirect' => ['http_reachable' => true, 'redirects_to_https' => $level >= 1, 'location' => $level >= 1 ? "https://{$host}/" : null],
            'php_fetch' => ['status' => 200, 'chain' => [], 'headers' => ['content-type' => 'text/html; charset=utf-8', 'server' => 'Apache/2.4.41 (Ubuntu)']],
        ];
    }
}
