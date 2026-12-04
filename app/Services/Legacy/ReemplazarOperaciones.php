<?php

namespace App\Services\Legacy;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class ReemplazarOperaciones
{
    public function aplicar(array $plan): array
    {
        if (($plan['version'] ?? null) !== 1 || ($plan['apto_para_importar'] ?? false) !== true
            || array_diff(array_keys($plan['tablas'] ?? []), NormalizarOperaciones::DESTINOS) !== []
            || count($plan['tablas']['procedimientos'] ?? []) < 1) {
            throw new RuntimeException('El plan no está completo o no es apto para importar.');
        }
        $estado = new EstadoDestino;
        $actual = $estado->capturar();
        if ($actual !== ($plan['destino_antes'] ?? null)) {
            throw new RuntimeException('La base de destino cambió desde la simulación. Genere un plan nuevo.');
        }
        if (DB::getDriverName() === 'mysql') {
            $tables = array_merge(EstadoDestino::OPERATIVAS, array_keys(EstadoDestino::MIXTAS));
            foreach (DB::select('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()') as $table) {
                if (in_array($table->TABLE_NAME, $tables, true) && strtoupper($table->ENGINE ?? '') !== 'INNODB') {
                    throw new RuntimeException('Todas las tablas operativas deben usar InnoDB para permitir rollback.');
                }
            }
        }

        return DB::transaction(function () use ($plan, $estado, $actual) {
            // Las tablas polimórficas también contienen teléfonos y direcciones de
            // sedes, empresas y empleados: solo se borran los registros operativos.
            foreach (EstadoDestino::MIXTAS as $table => $column) {
                DB::table($table)->whereIn($column, $estado->tipos($table))->delete();
            }
            // Evitar cascadas del vínculo de copias de órdenes al borrar sus padres.
            DB::table('ordenes_medicas')->whereNotNull('orden_origen_id')->update(['orden_origen_id' => null]);
            foreach (EstadoDestino::OPERATIVAS as $table) {
                DB::table($table)->delete();
            }
            foreach (NormalizarOperaciones::DESTINOS as $table) {
                $rows = $plan['tablas'][$table] ?? [];
                foreach (array_chunk($rows, 100) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
            }
            $despues = $estado->capturar();
            if ($despues['protegidas'] !== $actual['protegidas']) {
                throw new RuntimeException('Se detectó un cambio de configuración; se revierte toda la importación.');
            }
            foreach (['personas', 'ordenes_medicas', 'procedimientos', 'resultados', 'orden_examen'] as $table) {
                if (DB::table($table)->count() !== count($plan['tablas'][$table])) {
                    throw new RuntimeException('El conteo final no coincide con el plan; se revierte la importación.');
                }
            }
            foreach (['telefonos', 'correos_electronicos', 'direcciones'] as $table) {
                if (DB::table($table)->whereIn(EstadoDestino::MIXTAS[$table], $estado->tipos($table))->count() !== count($plan['tablas'][$table])) {
                    throw new RuntimeException('El conteo de contactos no coincide con el plan.');
                }
            }

            return ['conteos' => $despues['conteos_operativos'], 'catalogos_sin_cambios' => true];
        });
    }
}
