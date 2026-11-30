<x-app-layout>
    @php
        $subtitulo = $pendientesMuestra
            ? $procedimientos->total().' '.($procedimientos->total() === 1 ? 'pendiente' : 'pendientes').' de muestra · '.$sede->nombre
            : ($procedimientos->total() === 1 ? '1 procedimiento en proceso' : $procedimientos->total().' procedimientos en proceso');
    @endphp
    <x-index.page>
        <x-index.header title="Procedimientos" :subtitle="$subtitulo" />

        <nav class="flex flex-wrap gap-2" aria-label="Estado de los procedimientos">
            <a href="{{ route('procedimientos', ['estado' => \App\Estado::PENDIENTE->value]) }}"
                class="btn {{ $pendientesMuestra ? 'btn-primary' : 'btn-secondary' }}" @if ($pendientesMuestra) aria-current="page" @endif>
                Pendientes de muestra
            </a>
            <a href="{{ route('procedimientos') }}" class="btn {{ ! $pendientesMuestra ? 'btn-primary' : 'btn-secondary' }}" @unless ($pendientesMuestra) aria-current="page" @endunless>
                En proceso
            </a>
        </nav>

        @if ($pendientesMuestra)
            <p class="text-sm text-muted dark:text-slate-400">Se atiende primero al primero en registrarse. Los urgentes pasan al frente. Los números indican la posición actual en la cola de la sede, incluso al buscar.</p>
        @endif

        <x-index.card>
            <x-slot name="filters">
                <x-index.filter-bar :action="$pendientesMuestra ? route('procedimientos', ['estado' => \App\Estado::PENDIENTE->value]) : route('procedimientos')">
                    @if ($pendientesMuestra)
                        <input type="hidden" name="estado" value="{{ \App\Estado::PENDIENTE->value }}">
                    @endif
                    <x-index.search label="Buscar procedimientos" placeholder="Orden, documento, paciente o examen" />
                </x-index.filter-bar>
            </x-slot>

            @php
                $abreCaptura = ! $pendientesMuestra && auth()->user()->hasRole('prestador') && auth()->user()->can('registrar_resultado');
            @endphp

            <x-index.table class="min-w-[560px]">
                <x-slot name="head">
                    @if ($pendientesMuestra)
                        <th scope="col" class="w-24">Turno</th>
                    @endif
                    <th scope="col">Examen</th>
                    <th scope="col">Paciente</th>
                    <th scope="col" class="w-24">Orden</th>
                    <th scope="col" class="w-32">Fecha</th>
                    <th scope="col" class="w-36">Estado</th>
                    @if ($pendientesMuestra && auth()->user()->can('gestionar_procedimiento'))
                        <th scope="col">Acciones</th>
                    @endif
                    <th scope="col" class="w-10"><span class="sr-only">Abrir</span></th>
                </x-slot>

                @forelse ($procedimientos as $procedimiento)
                    @php
                        $url = $abreCaptura
                            ? route('resultados.create', $procedimiento)
                            : route('procedimientos.show', $procedimiento);
                    @endphp
                    <tr data-url="{{ $url }}" onclick="window.location.href=this.dataset.url">
                        @if ($pendientesMuestra)
                            <td class="tabular-nums font-semibold">
                                #{{ $procedimiento->turno_muestra }}
                                @if ((int) $procedimiento->turno_muestra === 1)
                                    <span class="cell-sub">Siguiente</span>
                                @endif
                            </td>
                        @endif
                        <td>
                            <a href="{{ $url }}" class="font-semibold text-text hover:text-primary-strong dark:text-slate-50">{{ $procedimiento->examen->nombre }}</a>
                        </td>
                        <td>
                            <span class="font-medium">{{ $procedimiento->orden->paciente->nombreCompleto() }}</span>
                            <span class="cell-sub">{{ $procedimiento->orden->paciente->numero_documento }}</span>
                        </td>
                        <td class="tabular-nums text-slate-600 dark:text-slate-300">#{{ $procedimiento->orden->numero }}</td>
                        <td class="tabular-nums text-slate-600 dark:text-slate-300">
                            {{ $procedimiento->created_at->format('d/m/Y') }}
                            @if ($pendientesMuestra)
                                <span class="cell-sub">{{ $procedimiento->created_at->format('H:i:s') }}</span>
                            @endif
                        </td>
                        <td>
                            <x-status-badge :estado="$procedimiento->estado" />
                            @if ($pendientesMuestra && $procedimiento->prioridad_muestra > 0)
                                <x-status-badge tone="danger" class="mt-1">Urgente</x-status-badge>
                            @endif
                            <x-solicitar-anulacion :procedimiento="$procedimiento" class="mt-2 text-xs" onclick="event.stopPropagation()" />
                        </td>
                        @if ($pendientesMuestra && auth()->user()->can('gestionar_procedimiento'))
                            <td onclick="event.stopPropagation()">
                                <div class="flex flex-wrap gap-2">
                                    @if ((int) $procedimiento->turno_muestra === 1)
                                        <form method="POST" action="{{ route('procedimientos.atender-muestra', $procedimiento) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-sm btn-primary">Iniciar toma</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('procedimientos.prioridad-muestra', $procedimiento) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="urgente" value="1">
                                        <button type="submit" class="btn btn-sm btn-secondary" aria-label="Mover al frente como urgente: {{ $procedimiento->examen->nombre }}, orden {{ $procedimiento->orden->numero }}">Urgente: al frente</button>
                                    </form>
                                    @if ($procedimiento->prioridad_muestra > 0)
                                        <form method="POST" action="{{ route('procedimientos.prioridad-muestra', $procedimiento) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="urgente" value="0">
                                            <button type="submit" class="btn btn-sm btn-secondary">Quitar urgencia</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        @endif
                        <td class="text-right"><x-index.chevron /></td>
                    </tr>
                @empty
                    <x-index.empty-row :colspan="$pendientesMuestra ? (auth()->user()->can('gestionar_procedimiento') ? 8 : 7) : 6">
                        {{ $pendientesMuestra ? 'No se encontraron procedimientos pendientes de muestra.' : 'No se encontraron procedimientos en proceso.' }}
                    </x-index.empty-row>
                @endforelse
            </x-index.table>

            <x-slot name="footer">
                <x-index.pagination :paginator="$procedimientos" />
            </x-slot>
        </x-index.card>
    </x-index.page>
</x-app-layout>
