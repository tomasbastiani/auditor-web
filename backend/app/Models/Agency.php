<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Agency extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'timezone', 'logo_path', 'primary_color', 'contact_email', 'contact_phone',
        'website', 'currency', 'hourly_rate', 'weekly_capacity_hours', 'monthly_audit_limit',
    ];

    protected $casts = [
        'hourly_rate' => 'float',
        'weekly_capacity_hours' => 'integer',
        'monthly_audit_limit' => 'integer',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function findingTypes(): HasMany
    {
        return $this->hasMany(FindingType::class);
    }

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }

    public function audits(): HasMany
    {
        return $this->hasMany(Audit::class);
    }
}
