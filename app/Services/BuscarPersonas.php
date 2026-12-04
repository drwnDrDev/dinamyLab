<?php

namespace App\Services;

use App\Models\Persona;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class BuscarPersonas
{
    public const CAMPOS_NOMBRE = ['primer_nombre', 'segundo_nombre', 'primer_apellido', 'segundo_apellido'];

    public function __construct(private SimilitudNombres $similitud)
    {
    }

    public function buscar(array $filtros, int $pagina = 1): LengthAwarePaginator
    {
        $consulta = Persona::query();
        if (filled($filtros['document_number'] ?? null)) {
            $this->contiene($consulta, 'numero_documento', $filtros['document_number']);
        }
        foreach (['email' => ['email', 'email'], 'phone' => ['telefonos', 'numero'], 'address' => ['direccion', 'direccion']] as $campo => [$relacion, $columna]) {
            if (blank($filtros[$campo] ?? null)) {
                continue;
            }
            $consulta->whereHas($relacion, function ($relacion) use ($campo, $columna, $filtros) {
                if ($campo === 'phone') {
                    $numero = preg_replace('/\D/', '', $filtros[$campo]);
                    $relacion->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(numero, ' ', ''), '-', ''), '(', ''), ')', ''), '+', ''), '.', '') LIKE ?", ['%'.$numero.'%']);
                } else {
                    $this->contiene($relacion, $columna, $filtros[$campo]);
                }
            });
        }

        $terminos = [];
        foreach (['name', ...self::CAMPOS_NOMBRE] as $campo) {
            $normalizado = SimilitudNombres::normalizar($filtros[$campo] ?? '');
            if (filled($filtros[$campo] ?? null) && $normalizado === '') {
                return new LengthAwarePaginator([], 0, 25, $pagina, ['path' => LengthAwarePaginator::resolveCurrentPath()]);
            }
            if ($normalizado !== '') {
                $terminos[$campo] = explode(' ', $normalizado);
            }
        }
        $relaciones = ['tipo_documento', 'email', 'telefonos', 'direccion'];
        if ($terminos === []) {
            return $consulta->with($relaciones)->orderBy('primer_apellido')->orderBy('id')->paginate(25, ['*'], 'page', $pagina);
        }

        $coincidencias = [];
        $aproximada = ($filtros['modo'] ?? 'aproximada') === 'aproximada';
        // Solo se recorren ID y nombres, por lotes. Los contactos se cargan para la página actual.
        foreach ($consulta->select(['id', ...self::CAMPOS_NOMBRE])->lazyById(500) as $persona) {
            $coincidencia = $this->evaluar($persona, $terminos, $aproximada);
            if ($coincidencia !== null) {
                $coincidencias[] = ['id' => $persona->id, ...$coincidencia];
            }
        }
        usort($coincidencias, fn ($a, $b) => [$a['aproximada'], $a['costo'], $a['id']] <=> [$b['aproximada'], $b['costo'], $b['id']]);
        $paginaActual = array_slice($coincidencias, ($pagina - 1) * 25, 25);
        $personas = Persona::with($relaciones)->whereKey(array_column($paginaActual, 'id'))->get()->keyBy('id');
        $resultados = collect($paginaActual)->map(function ($coincidencia) use ($personas) {
            $persona = $personas->get($coincidencia['id']);
            if ($persona) {
                $persona->setAttribute('coincidencia_aproximada', $coincidencia['aproximada']);
            }

            return $persona;
        })->filter()->values();

        return new LengthAwarePaginator($resultados, count($coincidencias), 25, $pagina, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
        ]);
    }

    private function contiene(Builder $consulta, string $columna, string $valor): void
    {
        $patron = '%'.strtr(mb_strtolower(trim($valor)), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $consulta->whereRaw("LOWER({$columna}) LIKE ? ESCAPE '!'", [$patron]);
    }

    private function evaluar(Persona $persona, array $terminos, bool $aproximada): ?array
    {
        $nombres = [];
        foreach (self::CAMPOS_NOMBRE as $campo) {
            $nombres[$campo] = explode(' ', SimilitudNombres::normalizar($persona->$campo ?? ''));
        }
        $costo = 0;
        $esAproximada = false;
        foreach ($terminos as $campo => $palabras) {
            $disponibles = $campo === 'name' ? array_merge(...array_values($nombres)) : $nombres[$campo];
            foreach ($palabras as $palabra) {
                $mejor = null;
                foreach ($disponibles as $disponible) {
                    if ($disponible === '') {
                        continue;
                    }
                    $actual = $this->similitud->comparar($palabra, $disponible, $aproximada);
                    if ($actual !== null && ($mejor === null || $actual < $mejor)) {
                        $mejor = $actual;
                    }
                    if ($mejor === 0) {
                        break;
                    }
                }
                if ($mejor === null) {
                    return null;
                }
                $costo += $mejor;
                $esAproximada = $esAproximada || $mejor >= 3;
            }
        }

        return ['costo' => $costo, 'aproximada' => $esAproximada];
    }
}
