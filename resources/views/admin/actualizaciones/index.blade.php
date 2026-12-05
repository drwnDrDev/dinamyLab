<x-app-layout>
    <x-slot name="title">Actualizaciones</x-slot>
    <x-index.page>
        <x-index.header title="Actualizar la aplicación" subtitle="Aplicar las migraciones pendientes y reconstruir las cachés desde el navegador.">
            <a href="{{ route('backups.index') }}" class="btn btn-secondary">Copias de seguridad</a>
        </x-index.header>

        <section class="surface space-y-3 p-5 text-sm">
            <p>Sincronice primero todos los archivos de la versión que va a instalar. Conserve una copia reciente de la base de datos; puede obtenerla desde esta aplicación o desde cPanel/phpMyAdmin.</p>
            <p>La actualización procesa un paso por petición y conserva el avance. No necesita consola ni un trabajador de colas. Mantenga esta página abierta mientras termina.</p>
            <p>Una migración que supere los límites de ejecución del hosting requiere revisar el estado de la base de datos desde su panel antes de continuar. No se repite automáticamente.</p>
        </section>

        @php
            $pasos = $estadoActual['pasos'] ?? [];
            $terminados = collect($pasos)->where('estado', 'completado')->count();
            $siguiente = $estadoActual['siguiente'] ?? null;
            $ocupado = $estadoActual['en_ejecucion'] ?? false;
            $bloqueado = $estadoActual['bloqueado'] ?? false;
            $completado = $estadoActual['completado'] ?? false;
            $etiquetas = ['pendiente' => 'Pendiente', 'ejecutando' => 'En ejecución', 'completado' => 'Completado', 'error' => 'Error', 'interrumpido' => 'Interrumpido'];
        @endphp
        @if(app()->isProduction() && is_file(public_path('hot')))
            <p role="alert" class="surface p-4">Se detectó el archivo public/hot en producción. Retírelo desde el Administrador de archivos del hosting: hace que el resto de la aplicación intente cargar los scripts del servidor de desarrollo.</p>
        @endif
        <section class="surface space-y-4 p-5" data-actualizador-web
            data-estado-url="{{ route('actualizaciones.index') }}"
            data-iniciar-url="{{ route('actualizaciones.iniciar') }}"
            data-avanzar-url="{{ route('actualizaciones.avanzar') }}">
            <div class="flex flex-wrap gap-3">
                <form method="POST" action="{{ route($siguiente ? 'actualizaciones.avanzar' : 'actualizaciones.iniciar') }}" data-aplicar-form>
                    @csrf
                    <input type="hidden" name="ejecucion" value="{{ $estadoActual['ejecucion'] ?? '' }}">
                    <input type="hidden" name="paso" value="{{ $siguiente ?? '' }}">
                    <button type="submit" class="btn btn-primary disabled:opacity-50" data-aplicar @disabled($errorActual || $ocupado || $bloqueado)>{{ $siguiente ? 'Aplicar siguiente paso' : 'Aplicar actualizaciones' }}</button>
                </form>
                <form method="GET" action="{{ route('actualizaciones.index') }}" data-consultar-form>
                    <button type="submit" class="btn btn-secondary disabled:opacity-50" data-consultar>Consultar estado</button>
                </form>
            </div>
            <p role="status" aria-live="polite" data-mensaje>
                @if($errorActual)
                    No se pudo consultar el estado de la actualización.
                @elseif($ocupado)
                    Hay una petición ejecutándose. Consulte el estado en unos segundos.
                @elseif($bloqueado)
                    La actualización requiere revisar la migración indicada antes de continuar.
                @elseif($completado)
                    Actualización completada.
                @elseif($estadoActual['ejecucion'] ?? null)
                    {{ $terminados }} de {{ count($pasos) }} pasos completados.
                @else
                    Listo para comprobar y aplicar las actualizaciones pendientes.
                @endif
            </p>
            <progress class="h-3 w-full" max="{{ max(1, count($pasos)) }}" value="{{ $terminados }}" data-progreso aria-label="Progreso de la actualización"></progress>
            <p role="alert" data-error class="rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-800" @if(!$errorActual) hidden @endif>{{ $errorActual }}</p>
            <ol class="space-y-2 text-sm" data-pasos>
                @foreach($pasos as $paso)
                    <li class="rounded border border-borders p-3 break-words">
                        {{ $etiquetas[$paso['estado']] ?? $paso['estado'] }} · {{ $paso['nombre'] }}
                        @if($paso['error'] ?? null)<p class="mt-2 text-red-700">{{ $paso['error'] }}</p>@endif
                    </li>
                @endforeach
            </ol>
            <p class="text-sm text-muted">Los formularios también funcionan sin JavaScript: prepare la actualización y aplique un paso cada vez. Consultar el estado no ejecuta migraciones.</p>
            <script type="application/json" data-estado-inicial>@json($estadoActual)</script>
        </section>
        <script type="module" async src="{{ asset('js/actualizaciones.js') }}?v={{ is_file(public_path('js/actualizaciones.js')) ? substr(hash_file('sha256', public_path('js/actualizaciones.js')), 0, 12) : '0' }}"></script>
    </x-index.page>
</x-app-layout>
