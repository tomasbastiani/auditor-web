<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class AgencyResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'timezone' => $this->timezone,
            'logo_url' => $this->logo_path ? url('/api/v1/public/agencies/'.$this->slug.'/logo').'?v='.$this->updated_at?->timestamp : null,
            'primary_color' => $this->primary_color,
            'contact_email' => $this->contact_email,
            'contact_phone' => $this->contact_phone,
            'website' => $this->website,
            'currency' => $this->currency,
            'hourly_rate' => (float) $this->hourly_rate,
            'weekly_capacity_hours' => (int) $this->weekly_capacity_hours,
            'monthly_audit_limit' => (int) $this->monthly_audit_limit,
        ];
    }
}
