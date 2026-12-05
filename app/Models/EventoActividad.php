<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventoActividad extends Model
{
    protected $table = 'eventos_actividad';

    public $timestamps = false;

    protected $guarded = ['id'];

    public const EVENTOS = [
        'backup.creado' => 'Creación de copia de seguridad',
        'backup.descargado' => 'Descarga de copia de seguridad',
        'backup.eliminado' => 'Eliminación de copia de seguridad',
        'sesion.iniciada' => 'Inicio de sesión',
        'sesion.cerrada' => 'Cierre de sesión',
        'usuario.registrado' => 'Registro de usuario',
        'paciente.creado' => 'Creación de paciente',
        'paciente.actualizado' => 'Actualización de paciente',
        'paciente.historia_consultada' => 'Acceso a ficha / historia clínica del paciente',
        'rips.reporte_consultado' => 'Consulta del reporte RIPS',
        'rips.descargados' => 'Generación y descarga de RIPS',
        'rips.pendientes_trasladados' => 'Traslado de pendientes a continuación de orden',
        'rips.responsable_asignado' => 'Asignación de responsable al generar RIPS',
        'rips.cuv_registrado' => 'Registro del CUV de un envío RIPS',
        'orden.creada' => 'Creación de orden',
        'resultado.creado' => 'Creación de resultado',
        'resultado.actualizado' => 'Actualización de resultados',
        'resultados.descargados' => 'Descarga de resultados (PDF)',
        'resultados.impresion_solicitada' => 'Solicitud de impresión de resultados',
        'resultados.lote_procesado' => 'Procesamiento por lotes',
        'procedimiento.prioridad_muestra_actualizada' => 'Cambio de prioridad en la cola de muestras',
        'procedimiento.turno_muestra_atendido' => 'Inicio de toma de muestra por turno',
        'procedimiento.anulacion_solicitada' => 'Solicitud de anulación de examen',
        'procedimiento.anulacion_aprobada' => 'Aprobación de anulación de examen',
        'procedimiento.anulacion_rechazada' => 'Rechazo de anulación de examen',
    ];

    protected function casts(): array
    {
        return ['detalles' => 'array'];
    }
}
