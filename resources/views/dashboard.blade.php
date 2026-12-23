<x-app-layout>

    {{-- ================================================================
         BANNER — suavizado con gradiente diagonal y decorativos tenues
    ================================================================ --}}
    <div class="relative w-full bg-gradient-to-br from-teal-700 to-primary px-8 py-10 pb-8 overflow-hidden">
        <div class="absolute -top-16 -right-16 w-80 h-80 bg-white/[0.05] rounded-full pointer-events-none"></div>
        <div class="absolute bottom-0 left-1/3 w-60 h-60 bg-white/[0.04] rounded-full translate-y-1/2 pointer-events-none"></div>
        <div class="absolute top-6 left-1/5 w-32 h-32 bg-white/[0.03] rounded-full pointer-events-none"></div>

        <div class="max-w-6xl mx-auto flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
            <div>
                <p class="text-white/50 text-xs font-medium tracking-widest uppercase">Bienvenido de nuevo</p>
                <h1 class="text-white text-4xl font-bold font-ubuntu mt-1">Hola, {{ auth()->user()->name }}</h1>
                <p class="text-white/65 text-base mt-1">{{ $empleado?->cargo }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @can('ver_examen')
                    <a href="{{ route('examenes') }}" aria-label="Ver exámenes"
                       class="flex items-center gap-2 bg-white/10 text-white border border-white/30 font-semibold px-5 py-3 rounded-xl hover:bg-white/20 transition-all duration-200 whitespace-nowrap">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24"
                             stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7l5 5v11a2 2 0 0 1-2 2Z" />
                        </svg>
                        Exámenes
                    </a>
                @endcan
                <a href="{{ route('ordenes.create') }}"
                   class="flex items-center gap-2 bg-white/90 text-teal-700 font-semibold px-5 py-3 rounded-xl shadow-sm hover:bg-white hover:shadow-md transition-all duration-200 whitespace-nowrap">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24"
                         stroke-width="2.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    Nueva Orden
                </a>
            </div>
        </div>
    </div>

    {{-- ================================================================
         CONTENIDO PRINCIPAL
    ================================================================ --}}
    <x-canva class="bg-transparent border-none shadow-none mt-4">

    <section data-dashboard-resumen data-url="{{ route('inicio.resumen') }}" aria-label="Resumen del dashboard" aria-busy="true">
        <p data-dashboard-status role="status" class="p-5 text-sm text-titles">Cargando estadísticas…</p>
        <button data-dashboard-retry type="button" class="mb-4 text-primary underline" hidden>Reintentar</button>
        <div data-dashboard-content></div>
    </section>
    <noscript>
        <p class="p-5 text-sm">Activa JavaScript para cargar las estadísticas. Las órdenes están disponibles abajo.</p>
    </noscript>

    <div class="mt-6 pb-4">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">
            {{-- ========================
                 ÓRDENES RECIENTES — full width (3/3)
            ======================== --}}
            <div class="lg:col-span-3 bg-white/80 dark:bg-slate-800/70 rounded-2xl shadow-lg border border-borders/40 dark:border-slate-700/50 overflow-hidden">

                <div class="px-6 py-4 border-b border-borders/40 dark:border-slate-700/50 flex items-center justify-between">
                    <div>
                        <h2 class="text-text dark:text-white font-semibold font-ubuntu text-lg">Órdenes Recientes</h2>
                        <p class="text-titles text-xs mt-0.5">Últimas órdenes en el sistema</p>
                    </div>
                    <a href="{{ route('ordenes') }}" class="text-xs text-primary hover:text-cyan-600 font-medium transition-colors">
                        Ver todas →
                    </a>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="bg-secondary/30 dark:bg-slate-700/30 text-left">
                                <th class="px-6 py-3 text-titles dark:text-cyan-400 font-medium text-xs uppercase tracking-wider">N°</th>
                                <th class="px-6 py-3 text-titles dark:text-cyan-400 font-medium text-xs uppercase tracking-wider">Fecha</th>
                                <th class="px-6 py-3 text-titles dark:text-cyan-400 font-medium text-xs uppercase tracking-wider">Paciente</th>
                                <th class="px-6 py-3 text-titles dark:text-cyan-400 font-medium text-xs uppercase tracking-wider text-center">Exámenes</th>
                                <th class="px-6 py-3 text-titles dark:text-cyan-400 font-medium text-xs uppercase tracking-wider text-center">Estado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-borders/30 dark:divide-slate-700/30">
                            @forelse ($ordenes as $orden)
                            <tr class="hover:bg-secondary/20 dark:hover:bg-slate-700/20 transition-colors duration-150">
                                <td class="px-6 py-1 font-semibold text-text dark:text-white">
                                    <a href="{{ route('ordenes.show', $orden) }}" class="text-primary hover:underline focus-visible:outline-primary" aria-label="Ver orden {{ $orden->numero }}">#{{ $orden->numero }}</a>
                                </td>
                                <td class="px-6 py-1 text-titles dark:text-slate-400 tabular-nums">{{ $orden->created_at->format('d/m/Y') }}</td>
                                <td class="px-6 py-1 text-text dark:text-white capitalize">{{ $orden->paciente->primer_nombre }} {{ $orden->paciente->primer_apellido }}</td>
                                <td class="px-6 py-1 text-center">
                                    <span class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-secondary/50 dark:bg-slate-700 text-titles dark:text-cyan-400 font-semibold text-xs">
                                        {{ $orden->procedimientos_count }}
                                    </span>
                                </td>
                                <td class="px-6 py-1 text-center">
                                    <a href="{{ route('ordenes.show', $orden->id) }}">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium transition-colors
                                            {{ $orden->terminada
                                                ? 'bg-emerald-50 text-emerald-600 hover:bg-emerald-100'
                                                : 'bg-amber-50 text-amber-600 hover:bg-amber-100' }}">
                                            {{ $orden->terminada ? 'Terminada' : 'Sin Terminar' }}
                                        </span>
                                    </a>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="5" class="px-6 py-10 text-center text-titles/50 text-sm">No hay órdenes registradas.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <x-index.pagination :paginator="$ordenes" />

            </div>

        </div>
    </div>

    </x-canva>

</x-app-layout>
