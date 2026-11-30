<?php

namespace App\Services;

use App\Models\Agency;
use App\Models\FindingType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Alta de agencia: agencia + usuario owner + copia del catálogo de hallazgos.
 */
class AgencyProvisioner
{
    /** @return array{0: Agency, 1: User} */
    public function create(string $agencyName, string $ownerName, string $email, string $password, array $agencyAttributes = []): array
    {
        return DB::transaction(function () use ($agencyName, $ownerName, $email, $password, $agencyAttributes) {
            $defaults = config('auditor.agency_defaults');
            $agency = Agency::create(array_merge([
                'name' => $agencyName,
                'slug' => $this->uniqueSlug($agencyName),
                'timezone' => $defaults['timezone'],
                'primary_color' => $defaults['primary_color'],
                'currency' => $defaults['currency'],
                'hourly_rate' => $defaults['hourly_rate'],
                'weekly_capacity_hours' => $defaults['weekly_capacity_hours'],
                'monthly_audit_limit' => $defaults['monthly_audit_limit'],
                'contact_email' => $email,
            ], $agencyAttributes));

            $user = User::create([
                'agency_id' => $agency->id,
                'name' => $ownerName,
                'email' => strtolower($email),
                'password' => Hash::make($password),
                'role' => User::ROLE_OWNER,
                'is_active' => true,
            ]);

            $this->copyCatalog($agency);

            return [$agency, $user];
        });
    }

    /** Copia (o completa) el catálogo por defecto en la agencia. No pisa ediciones existentes. */
    public function copyCatalog(Agency $agency): int
    {
        $existing = FindingType::withoutGlobalScopes()->where('agency_id', $agency->id)->pluck('code')->all();
        $count = 0;
        foreach (self::defaultCatalog() as $code => $row) {
            if (in_array($code, $existing, true)) {
                continue;
            }
            FindingType::withoutGlobalScopes()->create([
                'agency_id' => $agency->id,
                'code' => $code,
                'dimension' => $row['dimension'],
                'default_title' => $row['title'],
                'default_business_explanation' => $row['explanation'],
                'default_fix' => $row['fix'],
                'impact' => $row['impact'],
                'effort' => $row['effort'],
                'hours_min' => $row['hours'][0],
                'hours_max' => $row['hours'][1],
                'is_active' => true,
            ]);
            $count++;
        }

        return $count;
    }

    public static function defaultCatalog(): array
    {
        return require database_path('data/finding_types.php');
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'agencia';
        $slug = $base;
        $i = 2;
        while (Agency::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
