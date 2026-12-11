<x-app-layout>
    @php
        $puedeCambiarEstadoRemisiones = auth()->user()->hasAnyRole(['admin', 'prestador']);
    @endphp

    <x-slot name="header">
        <h2 class="font-semibold text-xl text-text leading-tight">
            Editar orden #{{ $orden->numero }}
        </h2>
    </x-slot>

    <x-canva class="space-y-6">
        <form id="editar-orden" method="POST" action="{{ route('ordenes.update', $orden) }}" class="space-y-6">
            @csrf
            @method('PUT')

            @if ($errors->any())
                <div role="alert" class="rounded-md border border-red-300 bg-red-50 p-4 text-red-800">
                    <p class="font-semibold">No fue posible guardar los cambios.</p>
                    <ul class="mt-2 list-inside list-disc">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    @if (collect($errors->all())->contains(fn ($error) => str_contains($error, 'No se puede quitar este examen')))
                        <p class="mt-2 font-semibold">Los resultados terminados se conservaron. Cree una nueva orden para solicitar otros exámenes.</p>
                    @endif
                </div>
            @endif

            @if (auth()->user()->hasRole('admin'))
                <section class="grid grid-cols-1 gap-4 rounded-lg border border-borders p-4 md:grid-cols-2">
                    <label class="text-sm text-titles">
                        Número de orden
                        <input
                            type="text"
                            name="numero"
                            maxlength="255"
                            required
                            value="{{ old('numero', $orden->numero) }}"
                            class="mt-1 w-full rounded-md border border-borders px-3 py-2"
                        >
                    </label>
                    <label class="text-sm text-titles">
                        Estado de la orden
                        <select name="estado_orden" required class="mt-1 w-full rounded-md border border-borders px-3 py-2">
                            <option value="pendiente" @selected(old('estado_orden', $orden->terminada ? 'completada' : 'pendiente') === 'pendiente')>Pendiente</option>
                            <option value="completada" @selected(old('estado_orden', $orden->terminada ? 'completada' : 'pendiente') === 'completada')>Completada</option>
                        </select>
                    </label>
                </section>
            @endif

            <section class="space-y-3">
                <h3 class="text-lg font-semibold text-titles">Exámenes</h3>
                <p class="text-sm text-text">Cambie la cantidad a cero para quitar un examen. Los procedimientos con resultados o terminados no se pueden quitar.</p>
                <div class="overflow-x-auto rounded-lg border border-borders">
                    <table class="w-full text-sm">
                        <thead class="bg-secondary text-left text-titles">
                            <tr>
                                <th class="px-3 py-2">Examen</th>
                                <th class="px-3 py-2">Valor unitario</th>
                                <th class="px-3 py-2">Cantidad</th>
                                <th class="px-3 py-2">Procedimientos terminados</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-borders">
                            @foreach ($orden->examenes as $examen)
                                @php
                                    $terminados = $orden->procedimientos
                                        ->where('examen_id', $examen->id)
                                        ->filter(fn ($procedimiento) => in_array($procedimiento->estado, [
                                            \App\Estado::TERMINADO->value,
                                            \App\Estado::ENTREGADO->value,
                                        ], true) || $procedimiento->resultado->isNotEmpty())
                                        ->count();
                                @endphp
                                <tr>
                                    <td class="px-3 py-2">{{ $examen->nombre }}</td>
                                    <td class="px-3 py-2">${{ number_format($examen->valor, 2) }}</td>
                                    <td class="px-3 py-2">
                                        <input
                                            type="number"
                                            name="examenes[{{ $examen->id }}]"
                                            min="{{ $terminados }}"
                                            max="255"
                                            required
                                            value="{{ old('examenes.'.$examen->id, $examen->pivot->cantidad) }}"
                                            class="w-24 rounded-md border border-borders px-2 py-1"
                                            aria-label="Cantidad de {{ $examen->nombre }}"
                                        >
                                    </td>
                                    <td class="px-3 py-2">{{ $terminados }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="space-y-3">
                <h3 class="text-lg font-semibold text-titles">Remisiones existentes</h3>
                @forelse ($orden->remisiones as $remision)
                    <div class="grid grid-cols-1 gap-3 rounded-lg border border-borders p-4 md:grid-cols-2" data-remision-row>

                            @if ($puedeCambiarEstadoRemisiones)
                                <label class="text-sm text-titles">Estado
                                    <select name="remisiones[{{ $remision->id }}][estado]" class="mt-1 w-full rounded-md border border-borders px-3 py-2">
                                        @foreach ($remision->estadosPermitidos() as $estado)
                                            <option value="{{ $estado->value }}" @selected(old("remisiones.{$remision->id}.estado", $remision->estado->value) === $estado->value)>{{ $estado->nombre() }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @else
                                <p class="text-sm text-titles">Estado: <x-status-badge :estado="$remision->estado" /></p>
                            @endif

                        <input type="hidden" name="remisiones[{{ $remision->id }}][id]" value="{{ $remision->id }}">
                        <p class="text-sm text-titles md:col-span-2">{{ $remision->nombre }} (CUP: {{ $remision->cup }}) — ${{ number_format($remision->valor, 2) }}</p>
                        <label class="text-sm text-titles md:col-span-2">
                            IPS externa registrada
                            <select
                                name="remisiones[{{ $remision->id }}][ips_externa_id]"
                                data-ips-externa
                                class="mt-1 w-full rounded-md border border-borders px-3 py-2"
                            >
                                <option value="">Otro profesional o IPS externa</option>
                                @foreach ($ipsExternas as $ipsExterna)
                                    <option value="{{ $ipsExterna->id }}" @selected(old("remisiones.{$remision->id}.ips_externa_id", $remision->ips_externa_id) == $ipsExterna->id)>
                                        {{ $ipsExterna->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                        <label class="text-sm text-titles md:col-span-2" data-destino-externo-wrapper>
                            Nombre del profesional o IPS externa
                            <input
                                type="text"
                                name="remisiones[{{ $remision->id }}][destino]"
                                value="{{ old("remisiones.{$remision->id}.destino", $remision->destino) }}"
                                maxlength="255"
                                class="mt-1 w-full rounded-md border border-borders px-3 py-2"
                            >
                        </label>
                        <label class="flex items-center gap-2 text-sm text-red-600 md:col-span-2">
                            <input type="checkbox" name="remisiones[{{ $remision->id }}][eliminar]" value="1" @checked(old("remisiones.{$remision->id}.eliminar"))>
                            Quitar esta remisión
                        </label>
                    </div>
                @empty
                    <p class="text-sm text-text">Esta orden no tiene remisiones.</p>
                @endforelse
            </section>

        </form>

        @php
            $datosAgregar = [
                'persona' => $orden->paciente->only('sexo'),
                'catalogo_examenes' => $examenes,
                'examenes_existentes' => $orden->examenes->map(fn ($examen) => $examen->only('id', 'nombre')),
                'remisiones_existentes' => $orden->remisiones->map(fn ($remision) => $remision->only('cup', 'nombre')),
                'examenes_nuevos' => array_values(old('examenes_nuevos', [])),
                'nuevas_remisiones' => array_values(old('nuevas_remisiones', [])),
            ];
        @endphp
        <article id="react-agregar-items-orden" data-datos='@json($datosAgregar)'></article>

        <section class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <label class="text-sm text-titles">
                Descuento en pesos
                <input type="number" form="editar-orden" name="descuento" min="0" step="0.01" value="{{ old('descuento', $orden->descuento) }}" class="mt-1 w-full rounded-md border border-borders px-3 py-2">
            </label>
            <label class="text-sm text-titles">
                Abono
                <input type="number" form="editar-orden" name="abono" min="0" step="0.01" value="{{ old('abono', $orden->abono) }}" class="mt-1 w-full rounded-md border border-borders px-3 py-2">
            </label>
            <label class="text-sm text-titles">
                Observaciones
                <textarea form="editar-orden" name="observaciones" maxlength="1000" rows="3" class="mt-1 w-full rounded-md border border-borders px-3 py-2">{{ old('observaciones', $orden->observaciones) }}</textarea>
            </label>
        </section>

        <div class="flex justify-end gap-3">
            <a href="{{ route('ordenes.show', $orden) }}" class="rounded-md border border-borders px-4 py-2 text-text">Cancelar</a>
            <button form="editar-orden" type="submit" class="rounded-md bg-primary px-4 py-2 text-white">Guardar cambios</button>
        </div>
    </x-canva>

    @vite(['resources/js/appOrden.jsx'])

    <script>
        (() => {
            document.querySelectorAll('[data-ips-externa]').forEach(select => {
                const actualizarDestino = () => {
                    const wrapper = select.closest('[data-remision-row]').querySelector('[data-destino-externo-wrapper]');
                    const input = wrapper.querySelector('input');
                    const isExternal = select.value === '';
                    wrapper.hidden = !isExternal;
                    input.required = isExternal;
                    if (!isExternal) input.value = '';
                };
                select.addEventListener('change', actualizarDestino);
                actualizarDestino();
            });
        })();
    </script>
</x-app-layout>
