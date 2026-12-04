<x-app-layout>
    <x-slot name="title">CUV, facturas y RIPS</x-slot>

    <x-index.page>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <a href="{{ route('reportes') }}" class="text-sm text-primary-strong hover:underline">← Reportes</a>
                <h1 class="mt-2 text-2xl font-bold text-text dark:text-slate-50">CUV, facturas y RIPS</h1>
                <p class="mt-1 text-sm text-muted dark:text-slate-400">Consulte cada factura, su validación y los procedimientos del envío RIPS.</p>
                @if ($sede)
                    <p class="mt-1 text-sm text-muted dark:text-slate-400">Sede: {{ $sede->nombre }}</p>
                @endif
            </div>
            <a href="{{ route('reportes') }}" class="btn btn-secondary">Generar RIPS</a>
        </div>

        <form method="GET" action="{{ route('reportes.cuv.index') }}" class="flex flex-wrap items-end gap-3">
            <x-index.search label="Buscar por factura o CUV" placeholder="Número de factura o CUV" maxlength="100" />
            <label class="text-sm text-text dark:text-slate-200">
                Estado del CUV
                <select name="estado" class="input mt-1">
                    <option value="">Todos</option>
                    <option value="registrado" @selected(request('estado') === 'registrado')>Con CUV</option>
                    <option value="pendiente" @selected(request('estado') === 'pendiente')>Pendiente de CUV</option>
                </select>
            </label>
            <button type="submit" class="btn btn-primary">Buscar</button>
            <a href="{{ route('reportes.cuv.index') }}" class="btn btn-secondary">Limpiar</a>
        </form>
        <x-input-error :messages="$errors->all()" />

        <section class="overflow-hidden rounded-xl border border-borders bg-white dark:border-slate-800 dark:bg-slate-900">
            <x-index.table>
                <x-slot name="head">
                    <th scope="col">Factura</th>
                    <th scope="col">Sede</th>
                    <th scope="col">Período RIPS</th>
                    <th scope="col">Procedimientos</th>
                    <th scope="col">CUV</th>
                    <th scope="col"><span class="sr-only">Detalle</span></th>
                </x-slot>
                @forelse ($envios as $envio)
                    <tr>
                        <td>
                            <a href="{{ route('reportes.cuv.show', $envio) }}" class="font-semibold text-primary-strong hover:underline">{{ $envio->numero_factura }}</a>
                        </td>
                        <td>{{ $envio->sede->nombre }}</td>
                        <td class="whitespace-nowrap">{{ $envio->fecha_inicio->format('d/m/Y') }} – {{ $envio->fecha_fin->format('d/m/Y') }}</td>
                        <td>{{ $envio->procedimientos_count }}</td>
                        <td>
                            @if ($envio->cuv)
                                <span class="block text-xs font-semibold text-emerald-700 dark:text-emerald-300">CUV registrado</span>
                                <span class="font-mono text-xs" title="{{ $envio->cuv }}">{{ substr($envio->cuv, 0, 16) }}…</span>
                            @else
                                <span class="text-sm text-amber-800 dark:text-amber-300">Pendiente de CUV</span>
                            @endif
                        </td>
                        <td><a href="{{ route('reportes.cuv.show', $envio) }}" class="text-sm font-semibold text-primary-strong hover:underline" aria-label="Ver detalle de la factura {{ $envio->numero_factura }}">Ver detalle →</a></td>
                    </tr>
                @empty
                    <x-index.empty-row colspan="6">No se encontraron envíos para estos filtros.</x-index.empty-row>
                @endforelse
            </x-index.table>
            <x-index.pagination :paginator="$envios" />
        </section>
    </x-index.page>
</x-app-layout>
