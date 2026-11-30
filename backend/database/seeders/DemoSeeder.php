<?php

namespace Database\Seeders;

use App\Models\Prospect;
use App\Models\Site;
use App\Models\User;
use App\Services\AgencyProvisioner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Datos de demo (sección 12 del SPEC). Credenciales solo para uso local.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $provisioner = app(AgencyProvisioner::class);

        // --- Agencia principal ---
        [$pixel, $owner] = $provisioner->create('Estudio Pixel', 'Olivia Dueña', 'owner@demo.test', 'password', [
            'primary_color' => '#7C3AED',
            'currency' => 'USD',
            'hourly_rate' => 30,
            'weekly_capacity_hours' => 10,
            'contact_email' => 'hola@estudiopixel.test',
            'contact_phone' => '+54 11 5555-0000',
            'website' => 'https://estudiopixel.test',
        ]);
        $member = User::create([
            'agency_id' => $pixel->id,
            'name' => 'Mateo Miembro',
            'email' => 'member@demo.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_MEMBER,
            'is_active' => true,
        ]);

        $prospects = [
            ['name' => 'Carla Gómez', 'company' => 'Panadería La Espiga', 'email' => 'carla@laespiga.test', 'status' => 'proposal_sent', 'notes' => 'Interesada en mejorar ventas online.'],
            ['name' => 'Diego Ruiz', 'company' => 'Ferretería Ruiz', 'email' => 'diego@ferreteriaruiz.test', 'status' => 'contacted'],
            ['name' => 'Lucía Paz', 'company' => 'Estudio Jurídico Paz', 'email' => 'lucia@estudiopaz.test', 'status' => 'lead'],
        ];
        $sites = [
            ['domain' => 'laespiga.test', 'label' => 'Sitio de la panadería'],
            ['domain' => 'ferreteriaruiz.test', 'label' => 'Tienda online'],
            ['domain' => 'estudiopaz.test', 'label' => 'Sitio institucional'],
        ];
        $siteModels = [];
        foreach ($prospects as $i => $p) {
            $prospect = Prospect::withoutGlobalScopes()->create($p + ['agency_id' => $pixel->id]);
            $siteModels[] = Site::withoutGlobalScopes()->create([
                'agency_id' => $pixel->id,
                'prospect_id' => $prospect->id,
                'domain' => $sites[$i]['domain'],
                'start_url' => 'https://'.$sites[$i]['domain'].'/',
                'label' => $sites[$i]['label'],
            ]);
        }

        // --- Segunda agencia, para probar el aislamiento ---
        [$other] = $provisioner->create('Agencia Ejemplo', 'Ernesto Ejemplo', 'owner@ejemplo.test', 'password', [
            'primary_color' => '#059669',
            'currency' => 'ARS',
            'hourly_rate' => 25000,
        ]);
        $otherProspect = Prospect::withoutGlobalScopes()->create([
            'agency_id' => $other->id, 'name' => 'Sofía Otra', 'company' => 'Vinoteca Otra', 'status' => 'lead',
        ]);
        $otherSite = Site::withoutGlobalScopes()->create([
            'agency_id' => $other->id, 'prospect_id' => $otherProspect->id,
            'domain' => 'vinotecaotra.test', 'start_url' => 'https://vinotecaotra.test/', 'label' => 'Vinoteca',
        ]);

        if (class_exists(DemoAuditsSeeder::class)) {
            app(DemoAuditsSeeder::class)->seed($pixel, $owner, $member, $siteModels, $other, $otherSite);
        }
    }
}
