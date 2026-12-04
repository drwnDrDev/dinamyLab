<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class CalcularPagoOrden
{
    public static function calcular(int|float|string $subtotal, int|float|string $descuento = 0, int|float|string $abono = 0): array
    {
        $subtotalCentavos = (int) round((float) $subtotal * 100);
        $descuentoCentavos = (int) round((float) $descuento * 100);
        $abonoCentavos = (int) round((float) $abono * 100);
        if ($descuentoCentavos < 0 || $descuentoCentavos > $subtotalCentavos) {
            throw ValidationException::withMessages(['descuento' => 'El descuento debe estar entre cero y el subtotal de la orden.']);
        }
        $totalPagar = $subtotalCentavos - $descuentoCentavos;
        if ($abonoCentavos < 0 || $abonoCentavos > $totalPagar) {
            throw ValidationException::withMessages(['abono' => 'El abono no puede ser mayor que el total después del descuento.']);
        }

        return [
            'descuento' => number_format($descuentoCentavos / 100, 2, '.', ''),
            'abono' => number_format($abonoCentavos / 100, 2, '.', ''),
            'total_pagar' => number_format($totalPagar / 100, 2, '.', ''),
        ];
    }
}
