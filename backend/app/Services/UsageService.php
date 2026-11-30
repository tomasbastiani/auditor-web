<?php

namespace App\Services;

use App\Models\Agency;
use App\Models\Audit;
use App\Models\UsageEvent;

class UsageService
{
    public function record(int $agencyId, string $type, array $payload = [], ?int $userId = null): UsageEvent
    {
        return UsageEvent::withoutGlobalScopes()->create([
            'agency_id' => $agencyId,
            'user_id' => $userId,
            'type' => $type,
            'payload' => $payload,
        ]);
    }

    /** Auditorías pedidas en el mes calendario actual (en la zona horaria de la agencia). */
    public function auditsThisMonth(Agency $agency): int
    {
        [$from, $to] = $this->monthRange($agency);

        return Audit::withoutGlobalScopes()
            ->where('agency_id', $agency->id)
            ->whereBetween('created_at', [$from, $to])
            ->count();
    }

    public function canRequestAudit(Agency $agency): bool
    {
        return $this->auditsThisMonth($agency) < $agency->monthly_audit_limit;
    }

    /** @return array{0: \Carbon\Carbon, 1: \Carbon\Carbon} en la zona de la app */
    public function monthRange(Agency $agency): array
    {
        $now = now($agency->timezone);

        return [
            $now->copy()->startOfMonth()->setTimezone(config('app.timezone')),
            $now->copy()->endOfMonth()->setTimezone(config('app.timezone')),
        ];
    }
}
