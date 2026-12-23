<x-app-layout>
    <x-slot name="title">
        Cotización de exámenes
    </x-slot>

    <div class="mx-auto max-w-4xl px-4 py-6">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden">
            <a href="{{ route('examenes') }}" class="rounded-md border border-borders px-4 py-2 text-text">
                Volver a exámenes
            </a>
            <button type="button" onclick="window.print()" class="rounded-md bg-primary px-4 py-2 text-white">
                Imprimir cotización
            </button>
        </div>

        <div class="rounded-xl border border-borders bg-white p-6 text-text shadow-sm print:border-0 print:p-0 print:shadow-none">
            <div class="mb-6 flex flex-wrap items-start justify-between gap-4 border-b border-borders pb-4">
                <div>
                    <h1 class="text-2xl font-bold">Cotización de exámenes</h1>
                    <p class="mt-1 text-sm text-gray-500">Fecha: {{ now()->format('d/m/Y') }}</p>
                    @if (session('sede'))
                        <p class="text-sm text-gray-500">Sede: {{ session('sede')->nombre }}</p>
                    @endif
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full table-auto">
                    <thead>
                        <tr class="border-b border-borders text-left">
                            <th class="px-3 py-2 font-semibold">CUP</th>
                            <th class="px-3 py-2 font-semibold">Examen</th>
                            <th class="px-3 py-2 text-right font-semibold">Cantidad</th>
                            <th class="px-3 py-2 text-right font-semibold">Valor unitario</th>
                            <th class="px-3 py-2 text-right font-semibold">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($examenes as $examen)
                            <tr class="border-b border-borders" data-cotizacion-fila data-valor="{{ $examen->valor }}">
                                <td class="px-3 py-2 font-mono text-sm">{{ $examen->cup }}</td>
                                <td class="px-3 py-2">{{ $examen->nombre }}</td>
                                <td class="px-3 py-2 text-right">
                                    <input type="number" min="1" step="1" value="1" data-cantidad
                                        aria-label="Cantidad de {{ $examen->nombre }}"
                                        class="w-20 rounded-md border border-borders px-2 py-1 text-right print:border-0">
                                </td>
                                <td class="px-3 py-2 text-right">
                                    <x-moneda :valor="$examen->valor" />
                                </td>
                                <td class="px-3 py-2 text-right">
                                    <x-moneda :valor="$examen->valor" data-subtotal />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="4" class="px-3 py-3 text-right font-semibold">Total</td>
                            <td class="px-3 py-3 text-right text-lg font-bold">
                                <x-moneda :valor="$total" data-total />
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <p class="mt-6 text-xs text-gray-500">
                Cotización válida el día de su emisión. Los valores están expresados en pesos colombianos.
            </p>
        </div>
    </div>

    <script>
        (function () {
            const formato = valor => '$' + Math.round(valor).toLocaleString('es-CO');
            const filas = document.querySelectorAll('[data-cotizacion-fila]');
            const totalEl = document.querySelector('[data-total]');

            function actualizar() {
                let total = 0;
                filas.forEach(fila => {
                    const valor = parseFloat(fila.dataset.valor) || 0;
                    const cantidadInput = fila.querySelector('[data-cantidad]');
                    let cantidad = parseInt(cantidadInput.value, 10);
                    if (!Number.isFinite(cantidad) || cantidad < 1) cantidad = 1;
                    const subtotal = valor * cantidad;
                    total += subtotal;
                    fila.querySelector('[data-subtotal]').textContent = formato(subtotal);
                });
                totalEl.textContent = formato(total);
            }

            filas.forEach(fila => fila.querySelector('[data-cantidad]').addEventListener('input', actualizar));
            actualizar();
        })();
    </script>
</x-app-layout>
