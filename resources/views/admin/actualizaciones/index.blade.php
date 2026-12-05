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

        <section class="surface space-y-4 p-5" data-actualizaciones
            data-estado-url="{{ route('actualizaciones.estado') }}"
            data-iniciar-url="{{ route('actualizaciones.iniciar') }}"
            data-avanzar-url="{{ route('actualizaciones.avanzar') }}">
            <div class="flex flex-wrap gap-3">
                <button type="button" class="btn btn-primary disabled:opacity-50" data-aplicar disabled>Aplicar actualizaciones</button>
                <button type="button" class="btn btn-secondary disabled:opacity-50" data-consultar>Consultar estado</button>
            </div>
            <p role="status" aria-live="polite" data-mensaje>Consultando el estado…</p>
            <progress class="h-3 w-full" max="1" value="0" data-progreso aria-label="Progreso de la actualización"></progress>
            <p role="alert" data-error class="rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-800" hidden></p>
            <ol class="space-y-2 text-sm" data-pasos></ol>
        </section>
        <noscript><p role="alert">Active JavaScript para aplicar las actualizaciones y consultar el avance.</p></noscript>
    </x-index.page>
</x-app-layout>
