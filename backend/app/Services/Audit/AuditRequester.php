<?php

namespace App\Services\Audit;

use App\Jobs\RunAuditJob;
use App\Models\Agency;
use App\Models\Audit;
use App\Models\Prospect;
use App\Models\Site;
use App\Models\UsageEvent;
use App\Models\User;
use App\Services\Security\UrlGuard;
use App\Services\UsageService;
use Illuminate\Validation\ValidationException;

/**
 * Encola auditorías aplicando UrlGuard y el límite mensual de la agencia.
 */
class AuditRequester
{
    public function __construct(private UrlGuard $guard, private UsageService $usage)
    {
    }

    /** POST /audits: crea o reutiliza el sitio a partir de la URL. */
    public function requestForUrl(User $user, string $rawUrl, ?int $prospectId = null): Audit
    {
        $url = $this->validateUrl($rawUrl);
        $domain = Site::normalizeDomain(parse_url($url, PHP_URL_HOST));

        if ($prospectId !== null) {
            // El global scope garantiza que el prospecto sea de la agencia
            Prospect::findOrFail($prospectId);
        }

        $site = Site::firstOrCreate(
            ['agency_id' => $user->agency_id, 'domain' => $domain],
            ['start_url' => $url, 'prospect_id' => $prospectId]
        );
        if ($prospectId !== null && $site->prospect_id !== $prospectId) {
            $site->update(['prospect_id' => $prospectId]);
        }

        return $this->queue($user, $site, $url);
    }

    /** POST /sites/{id}/audits */
    public function requestForSite(User $user, Site $site, ?string $rawUrl = null): Audit
    {
        $url = $this->validateUrl($rawUrl ?: $site->start_url);
        $host = Site::normalizeDomain(parse_url($url, PHP_URL_HOST));
        if ($host !== $site->domain) {
            throw ValidationException::withMessages(['url' => 'La URL tiene que ser del dominio '.$site->domain.'.']);
        }

        return $this->queue($user, $site, $url);
    }

    public function retry(Audit $audit): Audit
    {
        if ($audit->status !== Audit::STATUS_FAILED) {
            throw ValidationException::withMessages(['audit' => 'Solo se pueden reintentar auditorías fallidas.']);
        }
        $audit->forceFill([
            'status' => Audit::STATUS_QUEUED,
            'progress_step' => null,
            'error_message' => null,
            'started_at' => null,
            'finished_at' => null,
            'duration_ms' => null,
        ])->save();
        RunAuditJob::dispatch($audit->id);

        return $audit;
    }

    private function queue(User $user, Site $site, string $url): Audit
    {
        /** @var Agency $agency */
        $agency = $user->agency;
        if (! $this->usage->canRequestAudit($agency)) {
            throw ValidationException::withMessages([
                'url' => "Llegaste al límite de {$agency->monthly_audit_limit} auditorías de este mes. El contador se reinicia el mes próximo.",
            ]);
        }

        $audit = Audit::create([
            'agency_id' => $agency->id,
            'site_id' => $site->id,
            'requested_by' => $user->id,
            'url' => $url,
            'status' => Audit::STATUS_QUEUED,
        ]);
        $this->usage->record($agency->id, UsageEvent::AUDIT_REQUESTED, ['audit_id' => $audit->id, 'url' => $url], $user->id);

        RunAuditJob::dispatch($audit->id);

        return $audit;
    }

    private function validateUrl(string $raw): string
    {
        try {
            return $this->guard->validate($raw);
        } catch (\App\Services\Security\UnsafeUrlException $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }
    }
}
