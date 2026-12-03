<?php

namespace App\Http\Controllers;

use App\Services\BuscarPersonas;
use App\Services\ControlSede;
use App\Services\SimilitudNombres;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function search(Request $request, BuscarPersonas $buscador)
    {
        $sedeId = $request->user()->hasRole('admin')
            ? null
            : (int) ControlSede::autorizarSedeActiva($request)->id;
        $filtros = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'avanzada' => ['nullable', 'boolean'],
            'modo' => ['nullable', 'in:literal,aproximada'],
            'name' => ['nullable', 'string', 'max:100', 'regex:/\p{L}/u'],
            ...array_fill_keys(BuscarPersonas::CAMPOS_NOMBRE, ['nullable', 'string', 'max:100', 'regex:/\p{L}/u']),
            'document_number' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^(?=.*[0-9])\+?[0-9\s().-]+$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $filtros = array_map(fn ($valor) => is_string($valor) ? trim($valor) : $valor, $filtros);
        $query = $filtros['search'] ?? '';
        $campos = ['name', ...BuscarPersonas::CAMPOS_NOMBRE, 'document_number', 'email', 'phone', 'address'];
        $tieneFiltros = collect($filtros)->only($campos)->contains(fn ($valor) => filled($valor));
        if ($request->boolean('avanzada') || $tieneFiltros) {
            return $this->avanzada($request, $buscador, $filtros, $tieneFiltros);
        }
        if ($query === '') {
            return $this->avanzada($request, $buscador, [], false);
        }

        if (is_numeric($query)) {
            if (strlen($query) < 6) {
                $result = $this->buscarOrden($query, $sedeId)
                    ?? $this->buscarFactura($query, $sedeId)
                    ?? $this->buscarPersonaPorDocumento($query);
            } elseif (strlen($query) == 6) {
                $result = $this->buscarPersonaPorDocumento($query)
                    ?? $this->buscarExamenPorCup($query)
                    ?? $this->buscarFactura($query, $sedeId)
                    ?? $this->buscarOrden($query, $sedeId);
            } else {
                $result = $this->buscarPersonaPorDocumento($query)
                    ?? $this->buscarFactura($query, $sedeId)
                    ?? $this->buscarOrden($query, $sedeId);
            }
            return $result ?: $this->avanzada($request, $buscador, ['document_number' => $query], true);
        }

        $result = $this->buscarPersonaPorNombre($query)
            ?? $this->buscarExamenPorNombre($query);
        if ($result) {
            return $result;
        }
        if (SimilitudNombres::normalizar($query) === '') {
            return $this->avanzada($request, $buscador, [], false);
        }

        return $this->avanzada($request, $buscador, ['name' => $query], true);
    }

    private function avanzada(Request $request, BuscarPersonas $buscador, array $filtros, bool $buscar)
    {
        $filtros['modo'] = $filtros['modo'] ?? 'aproximada';
        $results = $buscar ? $buscador->buscar($filtros, (int) ($filtros['page'] ?? 1)) : null;
        $results?->appends(collect($filtros)->except(['search', 'page'])->put('avanzada', 1)->all());
        $error = ! $buscar && $request->boolean('avanzada') ? 'Ingrese al menos un campo para buscar.' : null;

        return view('search.busqueda_avanzada', compact('filtros', 'results', 'error'));
    }

    private function buscarOrden($query, ?int $sedeId)
    {
        $orden = \App\Models\Orden::where('numero', $query)
            ->when($sedeId !== null, fn ($orden) => $orden->where('sede_id', $sedeId))
            ->first();
        if ($orden) {
            return redirect()->route('ordenes.show', $orden->id);
        }
        return null;
    }

    private function buscarFactura($query, ?int $sedeId)
    {
        $factura = \App\Models\Factura::query()
            ->when($sedeId !== null, fn ($facturas) => $facturas->where('sede_id', $sedeId))
            ->find($query);
        if ($factura) {
            return redirect()->route('facturas.show', $factura->id);
        }
        return null;
    }

    private function buscarExamenPorCup($query)
    {
        if (\App\Models\Examen::where('cup', $query)->exists()) {
            return redirect()->route('examenes', ['busqueda' => $query]);
        }
        return null;
    }

    private function buscarPersonaPorDocumento($query)
    {
        $persona = \App\Models\Persona::where('numero_documento', $query)->first();
        if ($persona) {
            return redirect()->route('personas.show', $persona->id);
        }
        return null;
    }

    private function buscarPersonaPorNombre($query)
    {
        $patron = '%'.strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $hayCoincidencias = \App\Models\Persona::where(function ($personas) use ($patron) {
            foreach (BuscarPersonas::CAMPOS_NOMBRE as $campo) {
                $personas->orWhereRaw("{$campo} LIKE ? ESCAPE '!'", [$patron]);
            }
        })->exists();

        if ($hayCoincidencias) {
            return redirect()->route('personas', ['busqueda' => $query]);
        }

        return null;
    }

    private function buscarExamenPorNombre($query)
    {
        $patron = '%'.strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $hayCoincidencias = \App\Models\Examen::where(function ($examenes) use ($patron) {
            foreach (['nombre', 'nombre_alternativo', 'descripcion'] as $campo) {
                $examenes->orWhereRaw("{$campo} LIKE ? ESCAPE '!'", [$patron]);
            }
        })->exists();

        if ($hayCoincidencias) {
            return redirect()->route('examenes', ['busqueda' => $query]);
        }

        return null;
    }
}
