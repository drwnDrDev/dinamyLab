<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Procedimiento;
use App\Services\ControlSede;
use Illuminate\Http\Request;

class ProcedimientosController extends Controller
{
    public function destroy(Request $request, Procedimiento $procedimiento)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        ControlSede::autorizarProcedimiento($request, $procedimiento);
        abort_if($procedimiento->bloqueadoPorRips(), 409, 'No se puede eliminar un procedimiento exportado a RIPS.');
        abort(409, 'Los exámenes solo se pueden quitar desde la edición de la orden, si el procedimiento no ha terminado.');
    }
}
