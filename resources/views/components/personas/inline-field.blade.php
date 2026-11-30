@props([
    'persona',
    'campo',
    'etiqueta',
    'valor' => null,
    'texto' => null,
    'tipo' => 'text',
    'opciones' => [],
    'telefonoId' => null,
    'puedeEditar' => false,
])

<div class="flex flex-col gap-1 border-b border-borders py-4">
    <p class="text-titles font-normal leading-normal">{{ $etiqueta }}</p>
    <p class="font-normal leading-normal">{{ filled($texto) ? $texto : (filled($valor) ? $valor : 'Sin información') }}</p>

    @if($puedeEditar)
        @php
            $action = $telefonoId
                ? route('personas.telefonos.update', [$persona, $telefonoId])
                : route('personas.campo.update', [$persona, $campo]);
        @endphp
        <details class="mt-1">
            <summary class="cursor-pointer text-sm text-primary-strong">Editar</summary>
            <form method="POST" action="{{ $action }}" class="mt-2 flex flex-wrap items-end gap-2">
                @csrf
                @method('PATCH')
                <div class="min-w-48 flex-1">
                    <label for="{{ $campo }}-{{ $telefonoId ?? $persona->id }}" class="sr-only">{{ $etiqueta }}</label>
                    @if($tipo === 'select')
                        <select
                            id="{{ $campo }}-{{ $telefonoId ?? $persona->id }}"
                            name="{{ $campo }}"
                            class="w-full rounded-md border-borders bg-surface text-text"
                        >
                            <option value="">Sin especificar</option>
                            @foreach($opciones as $optionValue => $optionLabel)
                                <option value="{{ $optionValue }}" @selected((string) old($campo, $valor) === (string) $optionValue)>
                                    {{ $optionLabel }}
                                </option>
                            @endforeach
                        </select>
                    @else
                        <input
                            id="{{ $campo }}-{{ $telefonoId ?? $persona->id }}"
                            type="{{ $tipo }}"
                            name="{{ $campo }}"
                            value="{{ old($campo, $valor) }}"
                            @if($tipo === 'tel') maxlength="10" inputmode="numeric" @endif
                            class="w-full rounded-md border-borders bg-surface text-text"
                        >
                    @endif
                    @error($campo)
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
                <x-primary-button type="submit">Guardar</x-primary-button>
            </form>
        </details>
    @endif
</div>
