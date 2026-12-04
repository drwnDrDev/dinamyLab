<?php

namespace App\Observers;

use App\Estado;
use App\Models\Procedimiento;

class ProcedimientoObserver
{
    public function saving(Procedimiento $procedimiento): void
    {
        if ($procedimiento->estado !== Estado::PENDIENTE->value && $procedimiento->prioridad_muestra) {
            $procedimiento->prioridad_muestra = 0;
        }
    }

    public function saved(Procedimiento $procedimiento): void
    {
        $procedimiento->orden?->sincronizarEstado();
    }

    public function deleted(Procedimiento $procedimiento): void
    {
        $procedimiento->orden?->sincronizarEstado();
    }
}
