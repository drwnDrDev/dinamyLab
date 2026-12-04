<?php

namespace App\Services\Legacy;

use App\Models\Factura;
use App\Models\Orden;
use App\Models\Persona;
use App\Models\Procedimiento;
use Illuminate\Support\Facades\DB;

class EstadoDestino
{
    // Orden de borrado: dependientes antes que sus padres. Sin TRUNCATE ni DDL.
    public const OPERATIVAS = ['solicitudes_anulacion', 'resultado_cambios', 'resultados', 'orden_examen',
        'orden_remisiones', 'procedimientos', 'contacto_emergencias', 'afiliaciones_salud',
        'ordenes_medicas', 'factura_medio_pagos', 'facturas', 'rips_envios', 'personas'];

    public const MIXTAS = ['telefonos' => 'telefonoable_type', 'correos_electronicos' => 'emailable_type',
        'direcciones' => 'direccionable_type', 'redes_sociales' => 'redable_type', 'observaciones' => 'observable_type'];

    public function tipos(string $tabla): array
    {
        $classes = $tabla === 'observaciones' ? [Persona::class, Orden::class, Procedimiento::class, Factura::class] : [Persona::class];
        $tipos = [];
        foreach ($classes as $class) {
            $tipos[] = (new $class)->getMorphClass();
            $tipos[] = $class;
            $tipos[] = 'App\\'.class_basename($class);
        }

        return array_values(array_unique($tipos));
    }

    public function capturar(): array
    {
        $protected = $operational = $counts = [];
        $ignore = ['cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sessions', 'password_reset_tokens', 'personal_access_tokens', 'eventos_actividad'];
        foreach (DB::connection()->getSchemaBuilder()->getTableListing(schemaQualified: false) as $table) {
            if (in_array($table, $ignore, true)) {
                continue;
            }
            $rows = DB::table($table)->get()->map(fn ($r) => (array) $r)->all();
            if (in_array($table, self::OPERATIVAS, true)) {
                $operational[$table] = $this->hash($rows);
                $counts[$table] = count($rows);
            } elseif (isset(self::MIXTAS[$table])) {
                $column = self::MIXTAS[$table];
                $types = $this->tipos($table);
                $protected[$table] = $this->hash(array_filter($rows, fn ($r) => ! in_array($r[$column], $types, true)));
                $operational[$table] = $this->hash(array_filter($rows, fn ($r) => in_array($r[$column], $types, true)));
            } else {
                $protected[$table] = $this->hash($rows);
            }
        }
        ksort($protected);
        ksort($operational);
        $config = DB::connection()->getConfig();
        $connection = hash('sha256', json_encode(array_intersect_key($config, array_flip(['driver', 'host', 'port', 'database', 'unix_socket'])), JSON_THROW_ON_ERROR));

        return ['conexion' => $connection, 'protegidas' => $protected, 'operativas' => $operational, 'conteos_operativos' => $counts];
    }

    private function hash(array $rows): string
    {
        $encoded = array_map(function ($r) {
            ksort($r);

            return json_encode($r, JSON_THROW_ON_ERROR);
        }, $rows);
        sort($encoded, SORT_STRING);

        return hash('sha256', implode("\n", $encoded));
    }
}
