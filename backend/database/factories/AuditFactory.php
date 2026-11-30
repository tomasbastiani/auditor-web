<?php

namespace Database\Factories;

use App\Models\Audit;
use App\Models\Site;
use Illuminate\Database\Eloquent\Factories\Factory;

class AuditFactory extends Factory
{
    public function definition()
    {
        return [
            'site_id' => Site::factory(),
            'agency_id' => fn (array $attrs) => Site::withoutGlobalScopes()->find($attrs['site_id'])->agency_id,
            'url' => fn (array $attrs) => Site::withoutGlobalScopes()->find($attrs['site_id'])->start_url,
            'status' => Audit::STATUS_QUEUED,
        ];
    }

    public function completed(array $scores = [])
    {
        return $this->state(fn () => [
            'status' => Audit::STATUS_COMPLETED,
            'started_at' => now()->subMinutes(2),
            'finished_at' => now(),
            'duration_ms' => 60000,
            'scores' => $scores ?: ['overall' => 70, 'performance' => 70, 'seo' => 70, 'accessibility' => 70, 'security' => 70],
            'tech_stack' => [],
            'ai_driver' => 'fake',
        ]);
    }
}
