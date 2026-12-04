<x-app-layout>
    <x-slot name="header">
        <h2 class="font-bold text-2xl text-text leading-tight">
            {{ 'Historia' }}
        </h2>
    </x-slot>
    <x-canva>
        <div class="py-4 flex justify-between items-center">
            <div>
                <p class="text-2xl font-bold leading-tight tracking-[-0.015em]">{{ $persona->nombreCompleto() }}</p>
                <p class="text-titles">
                 <span id="tipo-documento">{{ $persona->tipo_documento->nombre }}</span>
                 <span id="numero-documento">{{ $persona->numero_documento }}</span>
                </p>
            </div>
            <div class="flex gap-2">
                    @if($puedeEditar)
                    <a href="{{ route('personas.edit', $persona) }}">
                        <x-primary-button type="button">Editar</x-primary-button>
                    </a>
                    @endif
                @can('crear_orden')
                <a href="{{route('ordenes.create',$persona)}}">
                    <x-secondary-button>Nueva Orden</x-secondary-button>
                </a>
                @endcan
            </div>
        </div>

        <div class="flex border-b border-borders">
            <h2 class="text-2xl font-bold leading-tight tracking-[-0.015em] p-4 border-b-4 border-primary">Información del Paciente</h2>
        </div>

        <div class="py-4 grid grid-cols-2" id="info">
            @if(auth()->user()->hasRole('admin'))
                <x-personas.inline-field
                    :persona="$persona" campo="tipo_documento_id" etiqueta="Tipo de documento"
                    :valor="$persona->tipo_documento_id" tipo="select" :opciones="$tiposDocumento->pluck('nombre', 'id')->all()"
                    :puede-editar="true"
                />
                <x-personas.inline-field
                    :persona="$persona" campo="numero_documento" etiqueta="Número de documento"
                    :valor="$persona->numero_documento" :puede-editar="true"
                />
            @else
                <div class="flex flex-col gap-1 border-b border-borders py-4">
                    <p class="text-titles font-normal leading-normal">Documento</p>
                    <p class="font-normal leading-normal">{{ $persona->tipo_documento->nombre }} {{ $persona->numero_documento }}</p>
                </div>
            @endif

            @foreach([
                'primer_nombre' => 'Primer nombre',
                'segundo_nombre' => 'Segundo nombre',
                'primer_apellido' => 'Primer apellido',
                'segundo_apellido' => 'Segundo apellido',
            ] as $campo => $etiqueta)
                <x-personas.inline-field
                    :persona="$persona" :campo="$campo" :etiqueta="$etiqueta"
                    :valor="$persona->{$campo}" :puede-editar="$puedeEditar"
                />
            @endforeach

            <x-personas.inline-field
                :persona="$persona" campo="fecha_nacimiento" etiqueta="Fecha de nacimiento"
                :valor="$persona->fecha_nacimiento?->format('Y-m-d')"
                :texto="$persona->fecha_nacimiento ? $persona->fecha_nacimiento->format('d/m/Y').' ('.$persona->edad().')' : null"
                tipo="date" :puede-editar="$puedeEditar"
            />
            <x-personas.inline-field
                :persona="$persona" campo="sexo" etiqueta="Sexo"
                :valor="$persona->sexo" :texto="$persona->sexo_nombre"
                tipo="select" :opciones="\App\Models\Sexo::opciones()" :puede-editar="$puedeEditar"
            />

            @forelse($persona->telefonos as $telefono)
                <x-personas.inline-field
                    :persona="$persona" campo="telefono" etiqueta="Teléfono"
                    :valor="$telefono->numero" tipo="tel" :telefono-id="$telefono->id"
                    :puede-editar="$puedeEditar"
                />
            @empty
                <x-personas.inline-field
                    :persona="$persona" campo="telefono" etiqueta="Teléfono"
                    tipo="tel" texto="No tiene teléfono registrado" :puede-editar="$puedeEditar"
                />
            @endforelse

            @php
                $direccionPaciente = $persona->direccion;
                $municipioActual = $direccionPaciente?->municipio;
                $textoMunicipio = $municipioActual
                    ? $municipioActual->municipio.' - '.$municipioActual->departamento
                    : 'Sin municipio';
                $afiliacion = $persona->afiliacionSalud;
                $tipoAfiliacion = $afiliacion?->tipoAfiliacion;
            @endphp
            <x-personas.inline-field
                :persona="$persona" campo="municipio_id" etiqueta="Municipio"
                :valor="$direccionPaciente?->municipio_id" :texto="$textoMunicipio"
                tipo="select" :opciones="$municipios->pluck('municipio', 'id')->all()"
                :puede-editar="$puedeEditar"
            />
            <x-personas.inline-field
                :persona="$persona" campo="direccion" etiqueta="Dirección"
                :valor="$direccionPaciente?->direccion" :puede-editar="$puedeEditar"
            />
            <x-personas.inline-field
                :persona="$persona" campo="eps" etiqueta="EPS"
                :valor="$afiliacion?->eps" :puede-editar="$puedeEditar"
            />
            <x-personas.inline-field
                :persona="$persona" campo="tipo_afiliacion" etiqueta="Tipo de afiliación"
                :valor="$afiliacion?->tipo_afiliacion"
                :texto="$tipoAfiliacion ? $tipoAfiliacion->codigo.' - '.$tipoAfiliacion->nombre : null"
                tipo="select" :opciones="$tiposAfiliacion->pluck('nombre', 'codigo')->all()"
                :puede-editar="$puedeEditar"
            />
        </div>

        <div class="flex border-b border-borders">
            <h2 class="text-2xl font-bold leading-tight tracking-[-0.015em] p-4 border-b-4 border-primary">Historia Clínica</h2>
        </div>
        <div class="py-4" id="historia-clinica">
            <p class="mb-3 text-titles">La historia clínica es de solo lectura y puede seleccionarse para imprimir o guardar.</p>
            @can('ver_resultado')
                <a href="{{ route('resultados.historia', $persona) }}">
                    <x-primary-button type="button">Seleccionar y descargar historia clínica</x-primary-button>
                </a>
            @endcan
        </div>

        @unless(auth()->user()->hasRole('agente'))
        <section class="otra_info  mt-6">

        <div class="flex border-b border-borders">
        <h2 class="text-2xl font-bold leading-tight tracking-[-0.015em] p-4 border-b-4 border-primary">Examenes en Proceso</h2>
        </div>
            <div class="py-4" id="historia">
                <div class="flex overflow-hidden rounded-xl border border-borders">
                    @if(isset($procedimientos['en proceso']) && $procedimientos['en proceso']->count() > 0)
                    <table class="flex-1">
                        <thead>
                            <tr class="">
                                <th class="p-2 border border-spacing-1 border-stone-900 text-text w-40 text-sm font-medium leading-normal">{{'Fecha'}}</th>
                                <th class="p-2 border border-spacing-1 border-stone-900 text-text w-40 text-sm font-medium leading-normal">{{'Orden'}}</th>
                                <th class="p-2 border border-spacing-1 border-stone-900 text-text w-40 text-sm font-medium leading-normal">{{'Procedimiento'}}</th>
                                <th class="p-2 border border-spacing-1 border-stone-900 text-text w-40 text-sm font-medium leading-normal">{{'Estado'}}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($procedimientos['en proceso'] as $procedimiento)

                            <tr class="border-t border-borders hover:bg-secondary">
                                <td colspan="4" class="p-0">
                                    @if(auth()->user()->hasRole('prestador') && auth()->user()->can('registrar_resultado'))
                                        <a href="{{ route('resultados.create', $procedimiento) }}" class="flex w-full h-full cursor-pointer px-4 py-2 text-inherit no-underline">
                                            <span class="w-40">{{ $procedimiento->created_at->format('Y-m-d') }}</span>
                                            <span class="w-40 text-center">{{ $procedimiento->orden_id }}</span>
                                            <span class="w-60 text-center">{{ $procedimiento->examen->nombre }}</span>
                                            <span class="w-40 text-end">{{ $procedimiento->estado }}</span>
                                        </a>
                                    @else
                                        <div class="flex w-full h-full px-4 py-2">
                                            <span class="w-40">{{ $procedimiento->created_at->format('Y-m-d') }}</span>
                                            <span class="w-40 text-center">{{ $procedimiento->orden_id }}</span>
                                            <span class="w-60 text-center">{{ $procedimiento->examen->nombre }}</span>
                                            <span class="w-40 text-end">{{ $procedimiento->estado }}</span>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @else
                    <p class="block text-center p-4">No existen registros aun</p>
                    @endif
                </div>
            </div>
        </section>
        @endunless
    </x-canva>
</x-app-layout>
