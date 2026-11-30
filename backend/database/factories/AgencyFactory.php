<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class AgencyFactory extends Factory
{
    public function definition()
    {
        $name = fake()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(5)),
            'timezone' => 'America/Argentina/Buenos_Aires',
            'primary_color' => '#1E40AF',
            'currency' => 'USD',
            'hourly_rate' => 30,
            'weekly_capacity_hours' => 10,
            'monthly_audit_limit' => 50,
        ];
    }
}
