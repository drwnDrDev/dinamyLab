<?php

namespace App\Services;

use App\Models\RipsEnvio;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistrarEnvioRips
{
    public function registrar(array $datos, ?string $numeroFactura = null): RipsEnvio
    {
        // El contador y el envío participan en la transacción de la exportación.
        // Todos los números, incluso los manuales, pasan por el mismo bloqueo.
        return DB::transaction(function () use ($datos, $numeroFactura) {
            $contador = DB::table('rips_consecutivos')->where('id', 1)->lockForUpdate()->first();
            $numeroFactura = strtoupper(trim($numeroFactura ?? ''));

            if ($numeroFactura === '') {
                $ultimo = $contador->ultimo;
                do {
                    $ultimo++;
                    $numeroFactura = 'RIPS'.now('America/Bogota')->format('Y').str_pad((string) $ultimo, 8, '0', STR_PAD_LEFT);
                } while (RipsEnvio::where('numero_factura', $numeroFactura)->lockForUpdate()->first(['id']));

                DB::table('rips_consecutivos')->where('id', 1)->update(['ultimo' => $ultimo]);
            }

            if (RipsEnvio::where('numero_factura', $numeroFactura)->lockForUpdate()->first(['id'])) {
                throw ValidationException::withMessages([
                    'numero_factura' => 'Este número de factura ya fue utilizado en un envío RIPS. Use otro número o deje el campo vacío para asignarlo automáticamente.',
                ]);
            }

            try {
                return RipsEnvio::create([...$datos, 'numero_factura' => $numeroFactura]);
            } catch (UniqueConstraintViolationException $exception) {
                // El índice único protege también ante escrituras simultáneas.
                throw ValidationException::withMessages([
                    'numero_factura' => 'Este número de factura ya fue utilizado en un envío RIPS. Intente nuevamente con otro número o con la asignación automática.',
                ]);
            }
        });
    }
}
