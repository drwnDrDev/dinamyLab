<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Resolucion extends Model
{
    protected $fillable = [
        'prefijo',
        'res_facturacion',
        'incio_facturacion',
        'fin_facturacion',
        'fecha_inicio',
        'fecha_fin',
        'activa',
        'uso_type',
        'uso_id',
    ];

    public function uso()
    {
        return $this->morphTo();
    }

    public function facturas()
    {
        return $this->hasMany(Factura::class);
    }

    protected function casts(): array
    {
        return [
            'incio_facturacion' => 'integer',
            'fin_facturacion' => 'integer',
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
            'activa' => 'boolean',
        ];
    }

    protected $table = 'resoluciones';
}
