<?php

namespace App\Services;

use App\Models\RipsEnvio;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RegistrarCuvRips
{
    public function registrar(RipsEnvio $envio, array $respuesta, User $usuario): RipsEnvio
    {
        $validador = Validator::make($respuesta, [
            'NumFactura' => ['required', 'string', 'max:20'],
            'CodigoUnicoValidacion' => ['required', 'string', 'regex:/\A[0-9a-fA-F]{96}\z/'],
        ]);
        if (($respuesta['ResultState'] ?? null) !== true || $validador->fails()) {
            throw ValidationException::withMessages([
                'respuesta_validacion' => 'Pegue una respuesta de validación aprobada (ResultState: true), con NumFactura y un CodigoUnicoValidacion de 96 caracteres hexadecimales.',
            ]);
        }

        $numeroFactura = strtoupper(trim($respuesta['NumFactura']));
        $cuv = strtolower($respuesta['CodigoUnicoValidacion']);

        return DB::transaction(function () use ($envio, $numeroFactura, $cuv, $usuario) {
            $envio = RipsEnvio::whereKey($envio->id)->lockForUpdate()->firstOrFail();
            if ($numeroFactura !== $envio->numero_factura) {
                throw ValidationException::withMessages([
                    'respuesta_validacion' => 'El número de factura de la respuesta no corresponde a este envío.',
                ]);
            }
            if ($envio->cuv !== null) {
                if ($envio->cuv !== $cuv) {
                    throw ValidationException::withMessages([
                        'respuesta_validacion' => 'Este envío ya tiene otro CUV registrado. No se puede sobrescribir.',
                    ]);
                }

                return $envio;
            }

            if (! $envio->procedimientos()->exists()) {
                throw ValidationException::withMessages([
                    'respuesta_validacion' => 'Este envío no tiene procedimientos asociados.',
                ]);
            }

            try {
                $envio->forceFill([
                    'cuv' => $cuv,
                    'cuv_registrado_at' => now(),
                    'cuv_registrado_por' => $usuario->id,
                ])->save();
            } catch (UniqueConstraintViolationException $exception) {
                throw ValidationException::withMessages([
                    'respuesta_validacion' => 'Este CUV ya está asociado a otro envío RIPS.',
                ]);
            }

            RegistrarActividad::registrar('rips.cuv_registrado', $envio, [
                'numero_factura' => $envio->numero_factura,
                'cantidad_procedimientos' => $envio->procedimientos()->count(),
            ], $usuario, usarContextoSesion: false);

            return $envio;
        });
    }
}
