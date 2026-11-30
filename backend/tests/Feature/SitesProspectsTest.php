<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Prospect;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitesProspectsTest extends TestCase
{
    use RefreshDatabase;

    public function test_prospect_crud(): void
    {
        $user = User::factory()->create();
        $this->actingAsUser($user);

        $id = $this->postJson('/api/v1/prospects', ['name' => 'Carla', 'company' => 'La Espiga', 'status' => 'lead'])
            ->assertCreated()->json('id');
        $this->getJson('/api/v1/prospects')->assertOk()->assertJsonPath('meta.total', 1);
        $this->putJson("/api/v1/prospects/{$id}", ['status' => 'won'])->assertOk()->assertJsonPath('status', 'won');
        $this->postJson('/api/v1/prospects', ['name' => 'X', 'status' => 'inventado'])->assertStatus(422);
        $this->deleteJson("/api/v1/prospects/{$id}")->assertNoContent();
        $this->assertSame(0, Prospect::withoutGlobalScopes()->count());
    }

    public function test_site_crud_normalizes_domain_and_rejects_duplicates(): void
    {
        $user = User::factory()->create();
        $this->actingAsUser($user);

        $res = $this->postJson('/api/v1/sites', ['url' => 'WWW.Ejemplo.com/', 'label' => 'Home'])->assertCreated();
        $this->assertSame('ejemplo.com', $res->json('domain'));
        $this->assertSame('https://www.ejemplo.com/', $res->json('start_url'));

        $this->postJson('/api/v1/sites', ['url' => 'https://ejemplo.com'])->assertStatus(422)->assertJsonValidationErrors('url');
        $this->postJson('/api/v1/sites', ['url' => 'http://127.0.0.1'])->assertStatus(422)->assertJsonValidationErrors('url');

        $id = $res->json('id');
        $this->getJson("/api/v1/sites/{$id}")->assertOk()->assertJsonStructure(['id', 'domain', 'history']);
        $this->putJson("/api/v1/sites/{$id}", ['label' => 'Nuevo'])->assertOk()->assertJsonPath('label', 'Nuevo');
        $this->deleteJson("/api/v1/sites/{$id}")->assertNoContent();
    }

    public function test_same_domain_allowed_in_different_agencies(): void
    {
        $this->actingAsUser(User::factory()->create());
        $this->postJson('/api/v1/sites', ['url' => 'ejemplo.com'])->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->actingAsUser(User::factory()->create());
        $this->postJson('/api/v1/sites', ['url' => 'ejemplo.com'])->assertCreated();
    }

    public function test_user_cannot_access_other_agency_sites_and_prospects(): void
    {
        $b = Agency::factory()->create();
        $siteB = Site::factory()->create(['agency_id' => $b->id]);
        $prospectB = Prospect::factory()->create(['agency_id' => $b->id]);

        $this->actingAsUser(User::factory()->create());

        $this->getJson('/api/v1/sites')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/prospects')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson("/api/v1/sites/{$siteB->id}")->assertNotFound();
        $this->putJson("/api/v1/sites/{$siteB->id}", ['label' => 'hack'])->assertNotFound();
        $this->deleteJson("/api/v1/sites/{$siteB->id}")->assertNotFound();
        $this->getJson("/api/v1/prospects/{$prospectB->id}")->assertNotFound();
        $this->putJson("/api/v1/prospects/{$prospectB->id}", ['name' => 'hack'])->assertNotFound();
        $this->deleteJson("/api/v1/prospects/{$prospectB->id}")->assertNotFound();
        // No se puede asociar un prospecto ajeno
        $this->postJson('/api/v1/sites', ['url' => 'nuevo.com', 'prospect_id' => $prospectB->id])->assertStatus(422);

        $this->assertNotSame('hack', $siteB->fresh()->label);
    }
}
