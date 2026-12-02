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

    protected function casts(): array
    {
        return ['fecha_inicio' => 'date', 'fecha_fin' => 'date'];
    }
}
