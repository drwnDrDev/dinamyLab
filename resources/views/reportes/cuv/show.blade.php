<x-app-layout>
    <x-slot name="title">CUV · Factura {{ $envio->numero_factura }}</x-slot>

    <x-index.page>
        <div>
            <a href="{{ route('reportes.cuv.index') }}" class="text-sm text-primary-strong hover:underline">← CUV, facturas y RIPS</a>
            <h1 class="mt-2 text-2xl font-bold text-text dark:text-slate-50">Factura {{ $envio->numero_factura }}</h1>
            <p class="mt-1 text-sm text-muted dark:text-slate-400">Validación y procedimientos del envío RIPS #{{ $envio->id }}</p>
        </div>

        @if (session('success'))
            <p role="status" class="rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</p>
        @endif

        <div class="grid gap-4 lg:grid-cols-3">
            <section class="rounded-xl border border-borders bg-white p-5 dark:border-slate-800 dark:bg-slate-900 lg:col-span-3">
                <h2 class="text-base font-semibold text-text dark:text-slate-50">Código Único de Validación (CUV)</h2>
                @if ($envio->cuv)
                    <p class="mt-3 break-all rounded-md bg-secondary p-3 font-mono text-sm text-text select-all dark:bg-slate-800 dark:text-slate-100">{{ $envio->cuv }}</p>
                    <p class="mt-2 text-sm text-muted dark:text-slate-400">Registrado el {{ $envio->cuv_registrado_at?->timezone('America/Bogota')->format('d/m/Y H:i') ?? 'fecha no disponible' }} por {{ $envio->registradoPor?->name ?? 'Usuario no disponible' }}.</p>
                @else
                    <p class="mt-3 text-sm font-medium text-amber-800 dark:text-amber-300">CUV pendiente de registrar.</p>
                @endif
            </section>

            <section class="rounded-xl border border-borders bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-3 text-base font-semibold text-text dark:text-slate-50">Factura del envío</h2>
                <dl class="space-y-3 text-sm">
                    <div><dt class="text-muted dark:text-slate-400">Número de factura</dt><dd class="font-semibold">{{ $envio->numero_factura }}</dd></div>
                    <div><dt class="text-muted dark:text-slate-400">Empresa</dt><dd>{{ $envio->sede->empresa?->razon_social ?? 'No disponible' }}</dd></div>
                    <div><dt class="text-muted dark:text-slate-400">NIT</dt><dd>{{ $envio->sede->empresa?->nit ?? 'No disponible' }}</dd></div>
                    <div><dt class="text-muted dark:text-slate-400">Sede</dt><dd>{{ $envio->sede->nombre }}</dd></div>
                </dl>
            </section>

            <section class="rounded-xl border border-borders bg-white p-5 dark:border-slate-800 dark:bg-slate-900 lg:col-span-2">
                <h2 class="mb-3 text-base font-semibold text-text dark:text-slate-50">Envío RIPS #{{ $envio->id }}</h2>
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-muted dark:text-slate-400">Período reportado</dt><dd>{{ $envio->fecha_inicio->format('d/m/Y') }} – {{ $envio->fecha_fin->format('d/m/Y') }}</dd></div>
                    <div><dt class="text-muted dark:text-slate-400">Fecha de generación</dt><dd>{{ $envio->created_at->timezone('America/Bogota')->format('d/m/Y H:i') }}</dd></div>
                    <div><dt class="text-muted dark:text-slate-400">Generado por</dt><dd>{{ $envio->usuario?->name ?? 'Usuario no disponible' }}</dd></div>
                    <div><dt class="text-muted dark:text-slate-400">Procedimientos enviados</dt><dd>{{ $procedimientos->total() }}</dd></div>
                </dl>
            </section>
        </div>

        @if (! $envio->cuv)
            <section class="rounded-xl border border-borders bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-base font-semibold text-text dark:text-slate-50">Registrar CUV de esta factura</h2>
                <p class="mt-2 text-sm text-muted dark:text-slate-400">Pegue la respuesta JSON de la validación recibida del Ministerio para la factura {{ $envio->numero_factura }}.</p>
                <form action="{{ route('rips.cuv.store') }}" method="POST" class="mt-4 space-y-3">
                    @csrf
                    <input type="hidden" name="envio_id" value="{{ $envio->id }}">
                    <x-input-label for="respuesta_validacion" :value="'Respuesta JSON de validación'" />
                    <textarea name="respuesta_validacion" id="respuesta_validacion" rows="5" required maxlength="262144"
                        aria-describedby="ayuda_respuesta_validacion" class="input h-auto w-full font-mono text-sm"
                        placeholder='{"ResultState": true, "NumFactura": "{{ $envio->numero_factura }}", "CodigoUnicoValidacion": "..."}'></textarea>
                    <p id="ayuda_respuesta_validacion" class="text-sm text-muted dark:text-slate-400">El número de factura debe coincidir con este envío. Se aceptan respuestas aprobadas con un CUV de 96 caracteres hexadecimales.</p>
                    <x-input-error :messages="$errors->all()" />
                    <button type="submit" class="btn btn-primary">Asociar CUV a este envío</button>
                </form>
            </section>
        @endif

        <section class="overflow-hidden rounded-xl border border-borders bg-white dark:border-slate-800 dark:bg-slate-900">
            <h2 class="p-4 text-base font-semibold text-text dark:text-slate-50">Procedimientos incluidos en el RIPS</h2>
            <x-index.table>
                <x-slot name="head">
                    <th scope="col">Orden</th>
                    <th scope="col">Paciente</th>
                    <th scope="col">Procedimiento</th>
                    <th scope="col">Fecha de atención</th>
                    <th scope="col">Estado</th>
                </x-slot>
                @forelse ($procedimientos as $procedimiento)
                    <tr>
                        <td>
                            @can('ver_orden')
                                <a href="{{ route('ordenes.show', $procedimiento->orden_id) }}" class="text-primary-strong hover:underline">{{ $procedimiento->orden?->numero ?? 'No disponible' }}</a>
                            @else
                                {{ $procedimiento->orden?->numero ?? 'No disponible' }}
                            @endcan
                        </td>
                        <td>{{ $procedimiento->orden?->paciente?->nombreCompleto() ?? 'No disponible' }}</td>
                        <td>{{ $procedimiento->examen?->nombre ?? 'No disponible' }}</td>
                        <td class="whitespace-nowrap">{{ $procedimiento->fecha?->format('d/m/Y H:i') }}</td>
                        <td><x-status-badge :estado="$procedimiento->estado" /></td>
                    </tr>
                @empty
                    <x-index.empty-row colspan="5">Este envío no tiene procedimientos asociados.</x-index.empty-row>
                @endforelse
            </x-index.table>
            <x-index.pagination :paginator="$procedimientos" />
        </section>
    </x-index.page>
</x-app-layout>
