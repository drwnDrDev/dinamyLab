<form action="{{ $action }}" method="POST" class="mx-auto max-w-3xl space-y-5">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div>
        <x-input-label for="sede_id" value="Sede" />
        <select id="sede_id" name="sede_id" required class="mt-1 block w-full rounded-md border-borders bg-secondary text-text">
            <option value="">Seleccione una sede</option>
            @foreach ($sedes as $sede)
                <option value="{{ $sede->id }}" @selected((string) old('sede_id', $resolucion->uso instanceof \App\Models\Sede ? $resolucion->uso_id : '') === (string) $sede->id)>
                    {{ $sede->nombre }}
                </option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('sede_id')" class="mt-2" />
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <div>
            <x-input-label for="prefijo" value="Prefijo" />
            <x-text-input id="prefijo" name="prefijo" maxlength="10" :value="old('prefijo', $resolucion->prefijo)" />
            <x-input-error :messages="$errors->get('prefijo')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="res_facturacion" value="Número de resolución DIAN" />
            <x-text-input id="res_facturacion" name="res_facturacion" maxlength="255" :value="old('res_facturacion', $resolucion->res_facturacion)" />
            <x-input-error :messages="$errors->get('res_facturacion')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="incio_facturacion" value="Número inicial autorizado" />
            <x-text-input id="incio_facturacion" name="incio_facturacion" type="number" min="0" :value="old('incio_facturacion', $resolucion->incio_facturacion)" />
            <x-input-error :messages="$errors->get('incio_facturacion')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="fin_facturacion" value="Número final autorizado" />
            <x-text-input id="fin_facturacion" name="fin_facturacion" type="number" min="0" :value="old('fin_facturacion', $resolucion->fin_facturacion)" />
            <x-input-error :messages="$errors->get('fin_facturacion')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="fecha_inicio" value="Fecha de inicio" />
            <x-text-input id="fecha_inicio" name="fecha_inicio" type="date" :value="old('fecha_inicio', $resolucion->fecha_inicio?->format('Y-m-d'))" />
            <x-input-error :messages="$errors->get('fecha_inicio')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="fecha_fin" value="Fecha de vencimiento" />
            <x-text-input id="fecha_fin" name="fecha_fin" type="date" :value="old('fecha_fin', $resolucion->fecha_fin?->format('Y-m-d'))" />
            <x-input-error :messages="$errors->get('fecha_fin')" class="mt-2" />
        </div>
    </div>

    <div>
        <input type="hidden" name="activa" value="0">
        <label for="activa" class="inline-flex items-center gap-2">
            <input id="activa" name="activa" type="checkbox" value="1" @checked((bool) old('activa', $resolucion->exists ? $resolucion->activa : true))>
            <span>Resolución activa</span>
        </label>
        <x-input-error :messages="$errors->get('activa')" class="mt-2" />
    </div>

    <div class="flex flex-wrap gap-3">
        <x-primary-button type="submit">{{ $submitLabel }}</x-primary-button>
        <a href="{{ route('resoluciones.index') }}" class="rounded-lg border border-borders px-4 py-2 text-text">Cancelar</a>
    </div>
</form>
