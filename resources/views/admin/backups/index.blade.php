<x-app-layout>
    <x-index.page>
        <x-index.header title="Copias de seguridad" subtitle="Respaldo de la base de datos completa de esta instancia.">
            <a href="{{ route('backups.index') }}" class="btn btn-secondary">Actualizar</a>
            <form method="POST" action="{{ route('backups.store') }}" id="crear-backup">
                @csrf
                <button type="submit" class="btn btn-primary disabled:opacity-50" @disabled($error || $limitacion)>Crear copia de seguridad</button>
            </form>
        </x-index.header>

        @if ($error)
            <p role="alert" class="rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200">{{ $error }}</p>
        @endif

        @if ($limitacion)
            <section role="alert" class="surface space-y-3 p-4 text-sm">
                <h2 class="font-semibold">Copia desde la aplicación no disponible en este servidor</h2>
                <p>{{ $limitacion }}</p>
                <p>Puede seguir descargando las copias existentes. Para obtener una nueva sin consola:</p>
                <ol class="list-decimal space-y-1 pl-5">
                    <li>En cPanel, abra <strong>Copias de seguridad</strong> y descargue la copia de la base de datos de esta instalación.</li>
                    <li>También puede abrir <strong>phpMyAdmin</strong>, seleccionar esa base de datos y exportar todas sus tablas en formato SQL, con estructura y datos.</li>
                    <li>Conserve el archivo descargado antes de aplicar las actualizaciones.</li>
                </ol>
            </section>
        @endif

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="surface p-4">
                <p class="text-sm text-muted">Copias disponibles</p>
                <p class="mt-1 text-xl font-semibold">{{ $cantidad }}</p>
            </div>
            <div class="surface p-4">
                <p class="text-sm text-muted">Espacio utilizado</p>
                <p class="mt-1 text-xl font-semibold">{{ \Illuminate\Support\Number::fileSize($bytes, precision: 2) }}</p>
            </div>
            <div class="surface p-4">
                <p class="text-sm text-muted">Última copia · {{ $zona }}</p>
                <p class="mt-1 font-semibold">{{ $ultima ? \Carbon\CarbonImmutable::createFromTimestamp($ultima['fecha'], $zona)->format('d/m/Y H:i:s') : 'Sin copias' }}</p>
            </div>
        </div>

        <div class="surface space-y-2 p-4 text-sm text-muted">
            <p>Las copias se descargan en formato SQL comprimido (.sql.gz). Incluyen los datos de todas las sedes de esta instancia.</p>
            <p>Retención automática: {{ config('backups.retention_days') }} días. Las copias vencidas se eliminan después de crear un respaldo correctamente.</p>
            @if (config('backups.enabled'))
                <p>Programación automática: <span class="font-mono">{{ config('backups.schedule') }}</span> ({{ $zona }}). Requiere que el programador de tareas del servidor esté activo.</p>
            @else
                <p>La programación automática está desactivada. Puede crear copias manualmente.</p>
            @endif
            <p>Descargue las copias a un lugar privado fuera del servidor. La creación puede tardar varios minutos.</p>
        </div>

        <x-index.card>
            <x-index.table>
                <x-slot name="head">
                    <th scope="col">Archivo</th>
                    <th scope="col">Fecha y hora · {{ $zona }}</th>
                    <th scope="col">Tamaño</th>
                    <th scope="col" class="text-right">Acciones</th>
                </x-slot>
                @forelse ($backups as $backup)
                    <tr>
                        <td class="break-all font-mono text-xs">{{ $backup['nombre'] }}</td>
                        <td class="whitespace-nowrap">{{ \Carbon\CarbonImmutable::createFromTimestamp($backup['fecha'], $zona)->format('d/m/Y H:i:s') }}</td>
                        <td class="whitespace-nowrap">{{ \Illuminate\Support\Number::fileSize($backup['bytes'], precision: 2) }}</td>
                        <td>
                            <div class="flex justify-end gap-2">
                                <a href="{{ route('backups.download', $backup['nombre']) }}" class="btn btn-sm btn-secondary" aria-label="Descargar {{ $backup['nombre'] }}">Descargar</a>
                                <form method="POST" action="{{ route('backups.destroy', $backup['nombre']) }}" data-eliminar-backup>
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm border border-red-300 text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-300 dark:hover:bg-red-950" aria-label="Eliminar {{ $backup['nombre'] }}">Eliminar</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <x-index.empty-row colspan="4">{{ $error ? 'No se pudo cargar el listado de copias.' : 'Aún no hay copias de seguridad disponibles.' }}</x-index.empty-row>
                @endforelse
            </x-index.table>
            <x-slot name="footer">
                <x-index.pagination :paginator="$backups" />
            </x-slot>
        </x-index.card>
    </x-index.page>

    <script>
        document.getElementById('crear-backup').addEventListener('submit', function () {
            const button = this.querySelector('button');
            button.disabled = true;
            button.textContent = 'Creando copia…';
        });
        document.querySelectorAll('[data-eliminar-backup]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (!window.confirm('¿Eliminar esta copia de seguridad? Esta acción no se puede deshacer.')) {
                    event.preventDefault();
                }
            });
        });
    </script>
</x-app-layout>
