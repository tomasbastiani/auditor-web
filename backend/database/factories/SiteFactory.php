<?php

namespace Database\Factories;

use App\Models\Agency;
use Illuminate\Database\Eloquent\Factories\Factory;

class SiteFactory extends Factory
{
    public function definition()
    {
        $domain = fake()->unique()->domainName();

        return [
            'agency_id' => Agency::factory(),
            'domain' => $domain,
            'start_url' => 'https://'.$domain.'/',
        ];
    }
}
