<?php

namespace App\Services;

use App\Estado;
use App\Models\Empleado;
use App\Models\Procedimiento;
use Illuminate\Validation\ValidationException;

class ResponsableProcedimiento
{
    public static function asignar(Procedimiento $procedimiento, string $estado): void
    {
        if ($procedimiento->empleado_id !== null
            || ! in_array($estado, [Estado::TERMINADO->value, Estado::ENTREGADO->value], true)) {
            return;
        }

        $procedimiento->empleado_id = self::predeterminado()->id;
    }

    public static function predeterminado(): Empleado
    {
        $empleado = Empleado::whereHas('user', fn ($query) => $query->role('prestador'))
            ->with('tipo_documento')->orderBy('id')->first();
        if (! $empleado) {
            throw ValidationException::withMessages(['empleado_id' => 'No hay un profesional PRESTADOR registrado en la aplicación. Registre uno antes de continuar.']);
        }
        if (blank($empleado->numero_documento) || blank($empleado->tipo_documento?->cod_rips)) {
            throw ValidationException::withMessages(['empleado_id' => 'El primer profesional PRESTADOR registrado no tiene tipo y número de documento completos. Complete su identificación antes de continuar.']);
        }

        return $empleado;
    }
}
