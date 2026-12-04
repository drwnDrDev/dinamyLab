<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RipsEnvio extends Model
{
    protected $guarded = ['id'];

    public function procedimientos()
    {
        return $this->hasMany(Procedimiento::class);
    }

    public function sede()
    {
        return $this->belongsTo(Sede::class);
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function registradoPor()
    {
        return $this->belongsTo(User::class, 'cuv_registrado_por');
    }

    protected function casts(): array
    {
        return ['fecha_inicio' => 'date', 'fecha_fin' => 'date', 'cuv_registrado_at' => 'datetime'];
    }
}
