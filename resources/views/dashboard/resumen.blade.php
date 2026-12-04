    {{-- El rol agente (sin otros roles) ve las tarjetas sin enlace a módulos que no navega. --}}
    @php
        $soloAgente = auth()->user()->hasExactRoles('agente');
    @endphp

    {{-- STAT CARDS --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">

        {{-- Procedimientos --}}
        <a @unless($soloAgente) href="{{ route('procedimientos') }}" @endunless aria-label="Ver procedimientos" class="block hover:-translate-y-0.5 hover:shadow-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 transition-all duration-200 bg-gradient-to-br from-primary/10 to-primary/20 dark:bg-slate-800/70 rounded-2xl shadow-lg shadow-primary/5 border border-borders/40 dark:border-slate-700/50 p-5">
            <div class="flex items-start justify-between">
                <div class="p-2.5 bg-primary/10 dark:bg-primary/20 rounded-xl">
                    <x-iconos.procedimientos :active="false" class="text-primary w-6 h-6" />
                </div>
                <span class="text-4xl font-bold font-ubuntu text-primary leading-none">{{ $totalProcedimientos }}</span>
            </div>
            <div class="mt-4">
                <p class="text-text dark:text-white font-semibold text-sm">Procedimientos</p>
                <p class="text-titles text-xs mt-0.5">Total registrados · Ver procedimientos →</p>
            </div>
        </a>

        {{-- Pacientes --}}
        <a @unless($soloAgente) href="{{ route('personas') }}" @endunless aria-label="Ver pacientes" class="block hover:-translate-y-0.5 hover:shadow-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 transition-all duration-200 bg-gradient-to-br from-teal-500/10 to-teal-500/20 dark:bg-slate-800/70 rounded-2xl shadow-lg shadow-teal-900/5 border border-borders/40 dark:border-slate-700/50 p-5">
            <div class="flex items-start justify-between">
                <div class="p-2.5 bg-teal-500/10 dark:bg-teal-500/20 rounded-xl">
                    <x-iconos.personas :active="false" class="text-teal-600 dark:text-teal-400 w-6 h-6" />
                </div>
                <span class="text-4xl font-bold font-ubuntu text-teal-600 dark:text-teal-400 leading-none">{{ $pacientesHoy }}</span>
            </div>
            <div class="mt-4">
                <p class="text-text dark:text-white font-semibold text-sm">Pacientes</p>
                <p class="text-titles text-xs mt-0.5">Con procedimientos registrados · Ver pacientes →</p>
            </div>
        </a>

        {{-- En Proceso --}}
        <a @unless($soloAgente) href="{{ route('procedimientos') }}" @endunless aria-label="Ver procedimientos en proceso" class="block hover:-translate-y-0.5 hover:shadow-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 transition-all duration-200 bg-gradient-to-br from-pink-500/10 to-pink-500/20 dark:bg-slate-800/70 rounded-2xl shadow-lg shadow-rose-900/5 border border-borders/40 dark:border-slate-700/50 p-5">
            <div class="flex items-start justify-between">
                <div class="p-2.5 bg-rose-400/10 dark:bg-rose-400/20 rounded-xl">
                    <x-iconos.resultados :active="false" class="text-rose-400 w-6 h-6" />
                </div>
                <span class="text-4xl font-bold font-ubuntu text-rose-400 leading-none">{{ $totalPendientes }}</span>
            </div>
            <div class="mt-4">
                <p class="text-text dark:text-white font-semibold text-sm">En Proceso</p>
                <p class="text-titles text-xs mt-0.5">Pendientes de resultado · Ver procesos →</p>
            </div>
        </a>

    </div>

    {{-- DATA --}}
    @php
        $barColors = [
            ['bar' => 'from-primary to-cyan-500',      'dot' => 'bg-primary'],
            ['bar' => 'from-teal-500 to-teal-600',     'dot' => 'bg-teal-500'],
            ['bar' => 'from-violet-400 to-violet-600', 'dot' => 'bg-violet-400'],
            ['bar' => 'from-amber-400 to-amber-500',   'dot' => 'bg-amber-400'],
            ['bar' => 'from-rose-400 to-pink-500',     'dot' => 'bg-rose-400'],
        ];

        $maxPendiente    = $pendientesByExamen->max('count') ?: 1;

        $strokeColors = ['#0eb4d1', '#14b8a6', '#a78bfa', '#fbbf24', '#fb7185'];
        $top5         = $procedimientosByExamen->take(5);
        $r            = 45;
        $circ         = 2 * M_PI * $r;
        $gap          = 3;
        $cumArc       = 0;
        $donutSegs    = [];
        foreach ($top5 as $i => $ex) {
            $pct         = $totalProcedimientos > 0 ? $ex['count'] / $totalProcedimientos : 0;
            $arcLen      = max(0, $pct * $circ - $gap);
            $donutSegs[] = [
                'arcLen'     => $arcLen,
                'dashoffset' => $circ - $cumArc,
                'color'      => $strokeColors[$i],
                'dot'        => $barColors[$i]['dot'],
                'examen'     => $ex['examen'],
                'count'      => $ex['count'],
                'pct'        => round($pct * 100),
            ];
            $cumArc += $pct * $circ;
        }
    @endphp

    {{-- GRID PRINCIPAL --}}
    <div class="mt-6 pb-4">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">

            {{-- ========================
                 EN PROCESO — barras (2/3)
            ======================== --}}
            <div class="h-full lg:col-span-2 bg-white/80 dark:bg-slate-800/70 rounded-2xl shadow-lg border border-rose-100/50 dark:border-rose-900/20 overflow-hidden">

                <div class="px-6 py-4 border-b border-rose-100/50 dark:border-rose-900/20 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="w-0.5 h-7 bg-gradient-to-b from-rose-300 to-rose-400 rounded-full shrink-0"></div>
                        <div>
                            <h2 class="text-text dark:text-white font-semibold font-ubuntu text-lg">En Proceso</h2>
                            <p class="text-rose-400/70 text-xs mt-0.5">Pendientes por tipo de examen</p>
                        </div>
                    </div>
                    <span class="text-3xl font-bold font-ubuntu text-rose-400/90">{{ $totalPendientes }}</span>
                </div>

                @if($pendientesByExamen->count() > 10)
                    <p class="px-6 pt-4 text-xs text-titles">Se muestran los 10 exámenes con más pendientes.
                        @unless($soloAgente)<a href="{{ route('procedimientos', ['estado' => \App\Estado::PROCESO->value]) }}" class="text-primary underline">Ver todos</a>@endunless
                    </p>
                @endif

                @if($pendientesByExamen->isEmpty())
                    <p class="px-6 py-8 text-center text-titles/50 text-sm">Sin procedimientos en proceso.</p>
                @else
                <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-x-10 gap-y-4">
                    @foreach($pendientesByExamen->take(10) as $item)
                    @php $barPct = round($item['count'] / $maxPendiente * 100); @endphp
                    <a @unless($soloAgente) href="{{ route('examenes.lote', $item['id']) }}" @endunless
                       aria-label="Procesar por lote: {{ $item['examen'] }}"
                       class="block rounded-lg p-2 -m-2 hover:bg-rose-50 dark:hover:bg-rose-950/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400 transition-colors">
                        <div class="flex items-center justify-between mb-1.5 gap-2">
                            <span class="text-sm text-text dark:text-white truncate max-w-[75%]">{{ $item['examen'] }}</span>
                            <span class="text-sm font-semibold text-rose-400">{{ $item['count'] }}</span>
                        </div>
                        <div class="h-2 w-full bg-rose-50 dark:bg-rose-950/20 rounded-full overflow-hidden">
                            <div class="h-full bg-gradient-to-r from-rose-300 to-rose-400 rounded-full"
                                 style="width: {{ $barPct }}%"></div>
                        </div>
                        <span class="block text-xs text-rose-500 dark:text-rose-300 mt-1.5">Procesar por lote →</span>
                    </a>
                    @endforeach
                </div>
                @endif

            </div>

            {{-- ========================
                 DISTRIBUCIÓN — donut (1/3)
            ======================== --}}
            <div class="bg-white/80 dark:bg-slate-800/70 rounded-2xl shadow-lg border border-borders/40 dark:border-slate-700/50 overflow-hidden">

                <div class="px-6 py-4 border-b border-borders/40 dark:border-slate-700/50">
                    <h2 class="text-text dark:text-white font-semibold font-ubuntu text-lg">Distribución</h2>
                    <p class="text-titles text-xs mt-0.5">Top 5 por tipo de examen</p>
                </div>

                <div class="px-6 py-5">
                    <div class="relative w-40 h-40 mx-auto mb-5">
                        <svg viewBox="0 0 120 120" class="w-full h-full -rotate-90">
                            <circle cx="60" cy="60" r="{{ $r }}" fill="none"
                                    stroke="rgb(207,228,232)" stroke-width="14" />
                            @foreach($donutSegs as $seg)
                            <circle cx="60" cy="60" r="{{ $r }}" fill="none"
                                    stroke="{{ $seg['color'] }}"
                                    stroke-width="14"
                                    stroke-linecap="butt"
                                    stroke-dasharray="{{ number_format($seg['arcLen'], 3, '.', '') }} {{ number_format($circ, 3, '.', '') }}"
                                    stroke-dashoffset="{{ number_format($seg['dashoffset'], 3, '.', '') }}" />
                            @endforeach
                        </svg>
                        <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                            <span class="text-2xl font-bold font-ubuntu text-text dark:text-white leading-none">{{ $totalProcedimientos }}</span>
                            <span class="text-xs text-titles mt-0.5">Total</span>
                        </div>
                    </div>

                    @forelse($donutSegs as $seg)
                    <div class="flex items-center justify-between py-1.5 border-b border-borders/30 dark:border-slate-700/30 last:border-0">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="w-2 h-2 rounded-full shrink-0 {{ $seg['dot'] }}"></span>
                            <span class="text-xs text-text dark:text-white truncate">{{ $seg['examen'] }}</span>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0 ml-2">
                            <span class="text-xs font-semibold text-text dark:text-white">{{ $seg['count'] }}</span>
                            <span class="text-xs text-titles/50">({{ $seg['pct'] }}%)</span>
                        </div>
                    </div>
                    @empty
                        <p class="text-sm text-titles/50 text-center py-4">Sin datos.</p>
                    @endforelse
                </div>

            </div>

        </div>
    </div>
