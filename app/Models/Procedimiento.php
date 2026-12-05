<?php

namespace App\Models;

use App\Estado;
use Illuminate\Database\Eloquent\Builder;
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
        if ($this->terminado_manualmente_at !== null) {
            return false;
        }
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

    public function puedeSolicitarAnulacion(): bool
    {
        return ! $this->trashed()
            && in_array($this->estado, [\App\Estado::PENDIENTE->value, \App\Estado::MUESTRA->value, \App\Estado::PROCESO->value], true)
            && $this->rips_procesado_at === null
            && $this->resultados_pdf_descargado_at === null;
    }

    public function solicitudesAnulacion()
    {
        return $this->hasMany(SolicitudAnulacion::class);
    }

    public function solicitudAnulacionPendiente()
    {
        return $this->hasOne(SolicitudAnulacion::class)->where('estado', 'pendiente');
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
    public function ripsEnvio()
    {
        return $this->belongsTo(RipsEnvio::class);
    }

    public function getCuvAttribute(): ?string
    {
        return $this->ripsEnvio?->cuv;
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

    public function scopePendientesDeMuestra(Builder $query): Builder
    {
        return $query->where('estado', Estado::PENDIENTE->value);
    }

    public function scopePendientesDeRips(Builder $query): Builder
    {
        return $query->whereIn('estado', [Estado::TERMINADO->value, Estado::ENTREGADO->value])
            ->whereNull('rips_procesado_at')->whereNull('rips_envio_id')->whereHas('orden');
    }

    public function scopeConResultadosPublicados(Builder $query): Builder
    {
        return $query->whereIn('estado', [Estado::TERMINADO->value, Estado::ENTREGADO->value])
            ->whereNull('terminado_manualmente_at')
            ->whereHas('resultado', fn ($resultados) => $resultados->whereNotNull('resultado')->whereRaw("TRIM(resultado) <> ''"));
    }

    public function registrarFinalizacionManual(string $estado): void
    {
        $finales = [Estado::TERMINADO->value, Estado::ENTREGADO->value];
        if (in_array($estado, $finales, true) && ! in_array($this->estado, $finales, true)) {
            $this->terminado_manualmente_at = now();
        } elseif (in_array($estado, [Estado::PENDIENTE->value, Estado::MUESTRA->value, Estado::PROCESO->value], true)) {
            $this->terminado_manualmente_at = null;
        }
    }

    public function scopeOrdenDeMuestra(Builder $query): Builder
    {
        return $query->orderByDesc('prioridad_muestra')->orderBy('created_at')->orderBy('id');
    }
    public function observaciones()
    {
        return $this->morphMany(Observacion::class, 'observable');
    }
    protected $casts = [
        'prioridad_muestra' => 'integer',
        'fecha' => 'datetime',
        'rips_procesado_at' => 'datetime',
        'resultados_pdf_descargado_at' => 'datetime',
        'terminado_manualmente_at' => 'datetime',
    ];


}
