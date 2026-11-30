<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Procedimiento extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'orden_id',
        'empleado_id',
        'examen_id',
        'factura_id',
        'fecha',
        'sede_id',
        'contacto_emergencia_id',
        'diagnostico_principal',
        'codigo_servicio',
        'diagnostico_relacionado',
        'codigo_finalidad',
        'codigo_modalidad',
        'codigo_via_ingreso',
        'estado',
    ];


    public function tieneResultadosPublicados(): bool
    {
        if (! in_array($this->estado, [\App\Estado::TERMINADO->value, \App\Estado::ENTREGADO->value], true)) {
            return false;
        }

        if ($this->relationLoaded('resultado')) {
            return $this->resultado->contains(fn (Resultado $resultado) => filled($resultado->resultado));
        }

        return $this->resultado()->whereNotNull('resultado')->whereRaw("TRIM(resultado) <> ''")->exists();
    }

    public function bloqueadoPorRips(): bool
    {
        return $this->rips_procesado_at !== null
            && in_array($this->estado, [
                \App\Estado::TERMINADO->value,
                \App\Estado::ENTREGADO->value,
                \App\Estado::ANULADO->value,
            ], true);
    }

    public function orden()
    {
        return $this->belongsTo(Orden::class);
    }

    public function procedimientosAdyacentesEnOrden(): array
    {
        $procedimientos = self::query()
            ->where('orden_id', $this->orden_id)
            ->where('id', '<>', $this->id);

        return [
            'anterior' => (clone $procedimientos)
                ->where('id', '<', $this->id)
                ->with('examen:id,nombre')
                ->orderByDesc('id')
                ->first(),
            'siguiente' => (clone $procedimientos)
                ->where('id', '>', $this->id)
                ->with('examen:id,nombre')
                ->orderBy('id')
                ->first(),
        ];
    }

    public function empleado()
    {
        return $this->belongsTo(Empleado::class);
    }
    public function isPrestador()
    {
        return $this->empleado->cargo == 'prestador';
    }
    public function examen()
    {
        return $this->belongsTo(Examen::class);
    }
    public function sede()
    {
        return $this->belongsTo(Sede::class);
    }
    public function contactoEmergencia()
    {
        return $this->belongsTo(ContactoEmergencia::class);
    }

    public function resultado(){
        return $this->hasMany(Resultado::class);
    }
    public function cambiosResultado()
    {
        return $this->hasMany(ResultadoCambio::class)->orderByDesc('created_at');
    }
    public function factura()
    {
        return $this->belongsTo(Factura::class);
    }
    public function finalidad()
    {
        return $this->belongsTo(Finalidad::class, 'codigo_finalidad', 'codigo');
    }
    public function modalidad()
    {
        return $this->belongsTo(Modalidad::class, 'codigo_modalidad', 'codigo');
    }
    public function viaIngreso()
    {
        return $this->belongsTo(ViaIngreso::class, 'codigo_via_ingreso', 'codigo');
    }
    public function diagnosticoPrincipal()
    {
        return $this->belongsTo(CodigoDiagnostico::class, 'diagnostico_principal', 'codigo');
    }
    public function diagnosticoRelacionado()
    {
        return $this->belongsTo(CodigoDiagnostico::class, 'diagnostico_relacionado', 'codigo');
    }
    public function servicioHabilitado()
    {
        return $this->belongsTo(ServicioHabilitado::class, 'codigo_servicio', 'codigo');
    }

    public function scopePendientes($query)
    {
        return $query->whereNull('resultados');
    }
    public function observaciones()
    {
        return $this->morphMany(Observacion::class, 'observable');
    }
    protected $casts = [
        'fecha' => 'datetime',
        'rips_procesado_at' => 'datetime',
        'resultados_pdf_descargado_at' => 'datetime',
    ];


}
