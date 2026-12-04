<x-app-layout>
    <x-slot name="title">
        {{ $procedimiento->orden->paciente->nombreCompleto() }} - {{ $procedimiento->examen->nombre }}
    </x-slot>
    <x-slot name="header">
        <h2 class="text-xl font-semibold">{{ $procedimiento->orden->paciente->nombreCompleto() }}</h2>
        <p>Edad: {{ $procedimiento->orden->paciente->edad() ?? 'No registrada' }}</p>
        <p>{{ $procedimiento->orden->paciente->tipo_documento?->cod_rips }} {{ $procedimiento->orden->paciente->numero_documento }}</p>
    </x-slot>
    <x-canva>
        @php
            $paciente = $procedimiento->orden->paciente;
            $contacto = $procedimiento->contactoEmergencia ?? $paciente->contactoEmergencia;
        @endphp

        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-bold text-secondary">{{ $procedimiento->examen->nombre }}</h2>
                <p class="text-sm text-gray-600">Orden #{{ $procedimiento->orden->numero }}</p>
            </div>
            <x-status-badge :estado="$procedimiento->estado" />
        </div>

        @if($procedimiento->terminado_manualmente_at)
            <p class="mb-4 text-sm">Finalizado manualmente. Incluido para RIPS; sin resultado publicado para imprimir.</p>
        @endif

        <section class="mb-6 rounded-lg border border-borders p-4">
            <h3 class="mb-3 text-base font-semibold">Información para la toma de muestra</h3>
            <dl class="grid gap-4 sm:grid-cols-2">
                <div>
                    <dt class="text-sm text-gray-600">Fecha y hora</dt>
                    <dd class="font-medium">{{ $procedimiento->fecha?->format('d/m/Y H:i') ?? 'No registrada' }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-gray-600">Sede</dt>
                    <dd class="font-medium">{{ $procedimiento->sede?->nombre ?? 'No registrada' }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-gray-600">Acompañante</dt>
                    @if ($contacto?->acompanante)
                        <dd class="font-medium">
                            {{ $contacto->acompanante->nombreCompleto() }}
                            <span class="block text-sm font-normal text-gray-600">
                                {{ $contacto->parentesco }}
                                @if ($contacto->acompanante->tipo_documento)
                                    · {{ $contacto->acompanante->tipo_documento->cod_rips }} {{ $contacto->acompanante->numero_documento }}
                                @endif
                            </span>
                        </dd>
                    @else
                        <dd class="font-medium">No registrado</dd>
                    @endif
                </div>
                @if (filled($procedimiento->orden->observaciones))
                    <div>
                        <dt class="text-sm text-gray-600">Indicaciones de la orden</dt>
                        <dd class="font-medium">{{ $procedimiento->orden->observaciones }}</dd>
                    </div>
                @endif
            </dl>
        </section>

        <section class="mb-6 rounded-lg border border-borders p-4">
            <h3 class="mb-2 text-base font-semibold">Consentimientos y autorizaciones</h3>
            <p class="text-sm text-gray-600">
                El sistema aún no registra el consentimiento informado ni la autorización para el uso de datos.
            </p>
        </section>

        @if(auth()->user()->can('ver_procedimiento') && !auth()->user()->hasRole('agente'))
            @if (! $procedimiento->bloqueadoPorRips() && ($procedimiento->estado !== \App\Estado::ANULADO->value || auth()->user()->hasRole('admin')))
                <form action="{{ route('procedimientos.observaciones', $procedimiento) }}" method="POST" class="my-4 flex flex-wrap items-end gap-3 rounded-lg border border-borders p-4">
                    @csrf
                    @method('PATCH')
                    <label class="min-w-52 flex-1 text-sm font-medium">
                        Cambiar estado
                        <select name="estado" required class="mt-1 w-full rounded-md border border-borders px-3 py-2">
                            @unless (auth()->user()->can('gestionar_procedimiento') || in_array($procedimiento->estado, [\App\Estado::PENDIENTE->value, \App\Estado::MUESTRA->value, \App\Estado::ENTREGADO->value], true))
                                <option value="" selected disabled>Selecciona un estado permitido</option>
                            @endunless
                            @foreach (\App\Estado::cases() as $estado)
                                @continue($estado === \App\Estado::ANULADO && ! auth()->user()->hasRole('admin'))
                                @continue(! auth()->user()->can('gestionar_procedimiento') && ! in_array($estado->value, [\App\Estado::PENDIENTE->value, \App\Estado::MUESTRA->value, \App\Estado::ENTREGADO->value], true))
                                <option value="{{ $estado->value }}" @selected($procedimiento->estado === $estado->value)>{{ ucfirst($estado->nombre()) }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if(auth()->user()->hasRole('admin') && !$procedimiento->empleado_id)
                        <label class="min-w-52 flex-1 text-sm font-medium">Profesional responsable si termina o entrega
                            <select name="empleado_id" class="mt-1 w-full rounded-md border border-borders px-3 py-2">
                                <option value="">Seleccionar profesional</option>
                                @foreach($profesionalesRips as $profesionalRips)
                                    <option value="{{ $profesionalRips->id }}">{{ $profesionalRips->user->name }}</option>
                                @endforeach
                            </select>
                            @error('empleado_id')<span role="alert">{{ $message }}</span>@enderror
                        </label>
                    @endif
                    <label class="min-w-52 flex-[2] text-sm font-medium">
                        Observación del cambio
                        <input name="observacion" value="{{ old('observacion') }}" required maxlength="255" class="mt-1 w-full rounded-md border border-borders px-3 py-2">
                        @error('observacion')
                            <span class="mt-1 block text-sm text-red-700">{{ $message }}</span>
                        @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Guardar estado</button>
                </form>
            @elseif ($procedimiento->bloqueadoPorRips())
                <p class="my-4 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">Este procedimiento fue exportado a RIPS y su estado está bloqueado.</p>
            @else
                <p class="my-4 text-sm">Este examen fue anulado. Solo administración puede modificar su estado.</p>
            @endif
        @endif

        @if ($procedimiento->observaciones->isNotEmpty())
            <section class="my-6">
                <h3 class="mb-3 text-base font-semibold">Historial de observaciones</h3>
                <ul class="space-y-2">
                    @foreach ($procedimiento->observaciones as $observacion)
                        <li class="rounded-md border border-borders p-3">
                            <p>{{ $observacion->observacion }}</p>
                            <time class="text-xs text-gray-600" datetime="{{ $observacion->created_at->toIso8601String() }}">
                                {{ $observacion->created_at->format('d/m/Y H:i') }}
                            </time>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @can('editar_orden')
            <a href="{{ route('ordenes.edit', $procedimiento->orden_id) }}" class="my-3 inline-block text-sm font-semibold text-primary underline">Editar exámenes de la orden</a>
        @endcan

        @if ($navegacion['anterior'] || $navegacion['siguiente'])
            <nav class="my-4 flex flex-wrap items-center justify-between gap-3" aria-label="Navegar por los exámenes de la orden">
                @if ($navegacion['anterior'])
                    <a class="text-primary underline" href="{{ route('procedimientos.show', $navegacion['anterior']) }}">
                        ← Anterior: {{ $navegacion['anterior']->examen->nombre }}
                    </a>
                @else
                    <span></span>
                @endif
                @if ($navegacion['siguiente'])
                    <a class="text-primary underline" href="{{ route('procedimientos.show', $navegacion['siguiente']) }}">
                        Siguiente: {{ $navegacion['siguiente']->examen->nombre }} →
                    </a>
                @endif
            </nav>
        @endif
    </x-canva>
</x-app-layout>
