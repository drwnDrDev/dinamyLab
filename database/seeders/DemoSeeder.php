<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Datos de demostración para desarrollo local. No usar en producción.
 *
 * Crea usuarios sintéticos y catálogos para desarrollo local.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CatalogoBaseSeeder::class);

        $admin = User::factory()->create([
            'name' => 'Admin Demo',
            'email' => 'admin.demo@example.test',
            'password' => Hash::make('password'),
        ]);
        $prestador = User::factory()->create([
            'name' => 'Profesional Demo',
            'email' => 'profesional.demo@example.test',
            'password' => Hash::make('password'),
        ]);
        $coordinador = User::factory()->create([
            'name' => 'Agente Demo AM',
            'email' => 'agente.am@example.test',
            'password' => Hash::make('password'),
        ]);
        $empleado = User::factory()->create([
            'name' => 'Agente Demo PM',
            'email' => 'agente.pm@example.test',
            'password' => Hash::make('password'),
        ]);

        $empleado->assignRole('agente');
        $admin->assignRole('admin');
        $prestador->assignRole('prestador');
        $coordinador->assignRole('agente');

        $this->call(EmpresaSeeder::class);
    }
}
