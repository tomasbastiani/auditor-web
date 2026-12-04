<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\FindingType;
use App\Models\User;
use App\Services\AgencyProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AgencySettingsTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->agency, $this->owner] = app(AgencyProvisioner::class)->create('Estudio Test', 'Dueña', 'owner@test.test', 'password123');
        $this->member = User::factory()->create(['agency_id' => $this->agency->id]);
    }

    public function test_member_cannot_manage_agency_users_or_catalog(): void
    {
        $this->actingAsUser($this->member);
        $this->getJson('/api/v1/agency')->assertForbidden();
        $this->putJson('/api/v1/agency', ['hourly_rate' => 1])->assertForbidden();
        $this->getJson('/api/v1/users')->assertForbidden();
        $this->postJson('/api/v1/users', ['name' => 'x', 'email' => 'x@x.test', 'password' => 'password123'])->assertForbidden();
        $this->getJson('/api/v1/finding-types')->assertForbidden();
        $this->assertSame(30.0, (float) $this->agency->fresh()->hourly_rate);
    }

    public function test_owner_updates_brand_rate_and_capacity(): void
    {
        $this->actingAsUser($this->owner);
        $this->putJson('/api/v1/agency', [
            'name' => 'Estudio Nuevo', 'primary_color' => '#ff0000', 'currency' => 'ARS',
            'hourly_rate' => 25000, 'weekly_capacity_hours' => 20, 'website' => 'https://estudio.test',
        ])->assertOk()
            ->assertJsonPath('name', 'Estudio Nuevo')
            ->assertJsonPath('primary_color', '#FF0000')
            ->assertJsonPath('currency', 'ARS')
            ->assertJsonPath('weekly_capacity_hours', 20);

        $this->putJson('/api/v1/agency', ['primary_color' => 'rojo'])->assertStatus(422)->assertJsonValidationErrors('primary_color');
        $this->putJson('/api/v1/agency', ['currency' => 'XXX'])->assertStatus(422);
        $this->putJson('/api/v1/agency', ['weekly_capacity_hours' => 0])->assertStatus(422);
        $this->putJson('/api/v1/agency', ['monthly_audit_limit' => 9999])->assertOk();
        $this->assertSame(50, $this->agency->fresh()->monthly_audit_limit);
    }

    public function test_logo_upload_and_public_serving(): void
    {
        $this->actingAsUser($this->owner);
        $png = UploadedFile::fake()->image('logo.png', 120, 60);
        $res = $this->post('/api/v1/agency/logo', ['logo' => $png], ['Accept' => 'application/json'])->assertOk();
        $this->assertNotNull($res->json('logo_url'));

        $path = $this->agency->fresh()->logo_path;
        Storage::disk(config('auditor.disk'))->assertExists($path);
        $this->get('/api/v1/public/agencies/'.$this->agency->slug.'/logo')->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->deleteJson('/api/v1/agency/logo')->assertOk()->assertJsonPath('logo_url', null);
        Storage::disk(config('auditor.disk'))->assertMissing($path);
    }

    public function test_logo_rejects_unsafe_svg_and_big_files(): void
    {
        $this->actingAsUser($this->owner);
        $bad = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->post('/api/v1/agency/logo', ['logo' => $bad], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('logo');

        $handler = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="x()"><rect/></svg>');
        $this->post('/api/v1/agency/logo', ['logo' => $handler], ['Accept' => 'application/json'])->assertStatus(422);

        $big = UploadedFile::fake()->image('logo.png')->size(2048);
        $this->post('/api/v1/agency/logo', ['logo' => $big], ['Accept' => 'application/json'])->assertStatus(422);

        $ok = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10" fill="#123456"/></svg>');
        $this->post('/api/v1/agency/logo', ['logo' => $ok], ['Accept' => 'application/json'])->assertOk();
        $this->get('/api/v1/public/agencies/'.$this->agency->slug.'/logo')->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');
    }

    public function test_owner_manages_members(): void
    {
        $this->actingAsUser($this->owner);
        $id = $this->postJson('/api/v1/users', ['name' => 'Nuevo', 'email' => 'Nuevo@Test.test', 'password' => 'password123'])
            ->assertCreated()->assertJsonPath('role', 'member')->assertJsonPath('email', 'nuevo@test.test')->json('id');

        $this->postJson('/api/v1/users', ['name' => 'Dup', 'email' => 'nuevo@test.test', 'password' => 'password123'])->assertStatus(422);
        $this->postJson('/api/v1/users', ['name' => 'Corta', 'email' => 'c@test.test', 'password' => '123'])->assertStatus(422);

        $this->assertCount(3, $this->getJson('/api/v1/users')->assertOk()->json('data'));

        $user = User::find($id);
        $user->createToken('web');
        $this->putJson('/api/v1/users/'.$id, ['is_active' => false])->assertOk()->assertJsonPath('is_active', false);
        $this->assertSame(0, $user->tokens()->count());

        $this->putJson('/api/v1/users/'.$this->owner->id, ['is_active' => false])->assertForbidden();
        $this->deleteJson('/api/v1/users/'.$this->owner->id)->assertForbidden();

        $this->deleteJson('/api/v1/users/'.$id)->assertNoContent();
        $this->assertNull(User::find($id));
    }

    public function test_owner_cannot_touch_users_of_another_agency(): void
    {
        $stranger = User::factory()->create();
        $this->actingAsUser($this->owner);
        $this->putJson('/api/v1/users/'.$stranger->id, ['name' => 'x'])->assertNotFound();
        $this->deleteJson('/api/v1/users/'.$stranger->id)->assertNotFound();
        $this->assertNotNull($stranger->fresh());
    }

    public function test_catalog_is_editable_and_isolated(): void
    {
        $this->actingAsUser($this->owner);
        $list = $this->getJson('/api/v1/finding-types?dimension=seo')->assertOk()->json('data');
        $this->assertNotEmpty($list);
        $this->assertSame(['seo'], array_values(array_unique(array_column($list, 'dimension'))));

        $type = FindingType::where('code', 'seo.missing_meta_description')->firstOrFail();
        $this->putJson('/api/v1/finding-types/'.$type->id, ['hours_min' => 1, 'hours_max' => 2, 'impact' => 5, 'is_active' => false])
            ->assertOk()->assertJsonPath('impact', 5)->assertJsonPath('is_active', false);
        $this->putJson('/api/v1/finding-types/'.$type->id, ['hours_min' => 5])->assertStatus(422);
        $this->putJson('/api/v1/finding-types/'.$type->id, ['impact' => 9])->assertStatus(422);

        [$otherAgency] = app(AgencyProvisioner::class)->create('Otra', 'Otro', 'otro@test.test', 'password123');
        $foreign = FindingType::withoutGlobalScopes()->where('agency_id', $otherAgency->id)->firstOrFail();
        $this->putJson('/api/v1/finding-types/'.$foreign->id, ['impact' => 1])->assertNotFound();
    }
}
