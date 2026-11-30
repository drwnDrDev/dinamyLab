<?php

namespace Database\Seeders;


use App\Models\Persona;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class EmpresaSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {



    $persona = Persona::create([
            // Datos de demostración.
            'grupo_sanguineo' => 'O',
            'factor_rh' => 'positivo',
            'primer_nombre'=>'Profesional',
            'segundo_nombre'=>'Demo',
            'primer_apellido'=>'Laboratorio',
            'segundo_apellido'=>'Sintetico',
            'tipo_documento_id' => \App\Models\TipoDocumento::idPorCodigoRips('CC'),
            'numero_documento'=>'9000000001',
            'fecha_nacimiento'=>'1990-01-01',
            'sexo'=>'M',
            'pais_origen'=>'170'
        ]);
  


        $persona->direccion()->create([
            'municipio_id'=>'11001',
            'direccion'=>'Direccion demo'
        ]);
        $persona->telefonos()->create([
            'numero'=>'3000000000',
        ]);

        $persona->redesSociales()->create([
            'nombre'=>'Red demo',
            'url'=>'https://example.test/perfil-demo',
            'perfil'=>'Perfil demostracion',
        ]);

        $empresa = \App\Models\Empresa::create([
            'nit'=>'9000000001-1',
            'razon_social'=>'LABORATORIO CLINICO DEMO',
            'nombre_comercial'=>'Laboratorio Demo',

        ]);
   

        $empresa->telefonos()->create([
            'numero'=>'3000000000'
        ]);

        $empresa->direccion()->create([
            'municipio_id'=>'11001',
            'direccion'=>'Direccion demo sede'
        ]);

    

        $sede = \App\Models\Sede::create([
            'nombre'=>'Laboratorio',
            'codigo_prestador'=>'000000000001',
            'logo'=>'014.png',
            'empresa_id'=>$empresa->id,

        ]);
        $sede->telefonos()->create([
            'numero'=>'3000000000'
        ]);
        $sede->direccion()->create([
            'municipio_id'=>'11001',
            'direccion'=>'Direccion demo sede'
        ]);

        $sede2 = \App\Models\Sede::create([
            'nombre'=>'Toma de muestras',
            'codigo_prestador'=>'000000000002',
            'logo'=>'015.png',
            'empresa_id'=>$empresa->id,

        ]);



        $sede2->direccion()->create([
            'municipio_id'=>'11001',
            'direccion'=>'Direccion demo sede'
        ]);

  

        $empleado = \App\Models\Empleado::create([
            'cargo'=>'Bacteriologa',
            'firma'=>'firma_demo.png',
            'tipo_documento_id' => \App\Models\TipoDocumento::idPorCodigoRips('CC'),
            'numero_documento'=>'9000000002',
            'fecha_nacimiento'=>'1990-01-01',
            'user_id'=>user::where('email', 'profesional.demo@example.test')->first()->id,
            'empresa_id'=>1,

        ]);


        $empleado->telefonos()->create([
            'numero'=>'3000000000'
        ]);


 

        $admon= \App\Models\Empleado::create([
            'cargo'=>'Administrador de sistema',   
            'tipo_documento_id' => \App\Models\TipoDocumento::idPorCodigoRips('CC'),
            'numero_documento'=>'9000000003',
            'fecha_nacimiento'=>'1990-01-01',
            'user_id'=>user::where('email', 'admin.demo@example.test')->first()->id,
            'empresa_id'=>1,

        ]);
        $admon->telefonos()->create([
            'numero'=>'3000000000'

        ]);

 

        $empleado2 = \App\Models\Empleado::create([

            'cargo'=>'secretaria',
            'tipo_documento_id' => \App\Models\TipoDocumento::idPorCodigoRips('CC'),
            'numero_documento'=>'9000000004',
            'fecha_nacimiento'=>'1990-01-01',
            'user_id'=>user::where('email', 'agente.am@example.test')->first()->id,
            'empresa_id'=>1,
        ]);

        $empleado3 = \App\Models\Empleado::create([

            'cargo'=>'secretaria',
            'tipo_documento_id' => \App\Models\TipoDocumento::idPorCodigoRips('CC'),
            'numero_documento'=>'9000000005',
            'fecha_nacimiento'=>'1990-01-01',
            'user_id'=>user::where('email', 'agente.pm@example.test')->first()->id,
            'empresa_id'=>1,

        ]);


     
        // Relacionar empleados y sedes por tabla intermedia (muchos a muchos)
        $empleado2->sedes()->attach([$sede2->id]);
        $empleado->sedes()->attach([$sede->id, $sede2->id]);
        $empleado3->sedes()->attach($sede2->id);
        $admon->sedes()->attach([$sede2->id, $sede->id]);
        

    }
}
