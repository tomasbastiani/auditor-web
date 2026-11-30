<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\FindingType;
use App\Models\User;
use App\Services\AgencyProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_creates_agency_owner_and_catalog_copy(): void
    {
        $res = $this->postJson('/api/v1/auth/register', [
            'agency_name' => 'Mi Agencia',
            'name' => 'Ana',
            'email' => 'ana@agencia.test',
            'password' => 'secreta123',
            'password_confirmation' => 'secreta123',
        ]);

        $res->assertCreated()->assertJsonStructure(['token', 'user' => ['id', 'role', 'agency' => ['id', 'slug']]]);
        $this->assertSame('owner', $res->json('user.role'));
        $agency = Agency::firstWhere('slug', 'mi-agencia');
        $this->assertNotNull($agency);
        $this->assertSame(
            count(AgencyProvisioner::defaultCatalog()),
            FindingType::withoutGlobalScopes()->where('agency_id', $agency->id)->count()
        );
    }

    public function test_register_validates_input(): void
    {
        $this->postJson('/api/v1/auth/register', ['email' => 'no-es-email'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['agency_name', 'name', 'email', 'password']);
    }

    public function test_login_returns_token_and_me_works(): void
    {
        $user = User::factory()->owner()->create(['email' => 'owner@x.test']);

        $token = $this->postJson('/api/v1/auth/login', ['email' => 'owner@x.test', 'password' => 'password'])
            ->assertOk()->json('token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'owner@x.test')
            ->assertJsonPath('data.agency.id', $user->agency_id);
    }

    public function test_login_with_wrong_password_fails(): void
    {
        User::factory()->create(['email' => 'a@x.test']);
        $this->postJson('/api/v1/auth/login', ['email' => 'a@x.test', 'password' => 'mala'])->assertStatus(422);
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->create(['email' => 'off@x.test', 'is_active' => false]);
        $this->postJson('/api/v1/auth/login', ['email' => 'off@x.test', 'password' => 'password'])->assertStatus(403);
    }

    public function test_access_denied_without_token(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->withHeader('Authorization', 'Bearer token-invalido')->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_logout_revokes_token(): void
    {
        User::factory()->create(['email' => 'b@x.test']);
        $token = $this->postJson('/api/v1/auth/login', ['email' => 'b@x.test', 'password' => 'password'])->json('token');

        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
