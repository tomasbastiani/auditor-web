<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Prospect;
use App\Models\Site;
use App\Support\CurrentAgency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgencyScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CurrentAgency::clear();
        parent::tearDown();
    }

    public function test_global_scope_filters_by_current_agency(): void
    {
        $a = Agency::factory()->create();
        $b = Agency::factory()->create();
        Site::factory()->count(2)->create(['agency_id' => $a->id]);
        Site::factory()->count(3)->create(['agency_id' => $b->id]);

        CurrentAgency::set($a->id);
        $this->assertSame(2, Site::count());
        CurrentAgency::set($b->id);
        $this->assertSame(3, Site::count());
        CurrentAgency::clear();
        $this->assertSame(5, Site::count());
    }

    public function test_creating_assigns_current_agency(): void
    {
        $a = Agency::factory()->create();
        CurrentAgency::set($a->id);
        $p = Prospect::create(['name' => 'Juan', 'status' => 'lead']);
        $this->assertSame($a->id, $p->agency_id);
    }
}
