<x-app-layout>
    <x-slot name="title">
        Cotización de exámenes
    </x-slot>

    <style>
        .cotizacion-impresion {
            display: none;
        }

        @media print {
            .cotizacion-builder {
                display: none !important;
            }

            .cotizacion-impresion {
                display: block !important;
            }

            .cotizacion-impresion table {
                width: 100%;
                border-collapse: collapse;
            }

            .cotizacion-impresion th,
            .cotizacion-impresion td {
                border-bottom: 1px solid #d1d5db;
            }

            .cotizacion-impresion thead {
                display: table-header-group;
            }

            .cotizacion-impresion tr {
                break-inside: avoid;
            }

            .cotizacion-respaldo button,
            .cotizacion-respaldo form,
            .cotizacion-respaldo .fixed {
                display: none !important;
            }
        }
    </style>

    <div class="mx-auto max-w-5xl px-4 py-6">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden">
            <a href="{{ route('examenes') }}" class="rounded-md border border-borders px-4 py-2 text-text">
                Volver a exámenes
            </a>
            <button type="button" onclick="window.print()" class="rounded-md bg-primary px-4 py-2 text-white">
                Imprimir cotización
            </button>
        </div>

        <div class="rounded-xl border border-borders bg-white p-6 text-text shadow-sm print:border-0 print:p-0 print:shadow-none">
            <div class="mb-6 flex flex-wrap items-start justify-between gap-6 border-b border-borders pb-4">
                <div>
                    <h1 class="text-2xl font-bold">Cotización de exámenes</h1>
                    <p class="mt-1 text-sm text-gray-500">Fecha: {{ now()->format('d/m/Y') }}</p>

                    @if ($sedeCotizacion)
                        <div class="mt-3 space-y-0.5 text-sm text-gray-700" data-sede-cotizacion>
                            <p class="text-base font-semibold text-text">{{ $sedeCotizacion['nombre'] }}</p>
                            @if (filled($sedeCotizacion['empresa'] ?? null))
                                <p>
                                    {{ $sedeCotizacion['empresa'] }}
                                    @if (filled($sedeCotizacion['nit'] ?? null))
                                        · NIT {{ $sedeCotizacion['nit'] }}
                                    @endif
                                </p>
                            @endif
                            @if (! empty($sedeCotizacion['telefonos']))
                                <p>Teléfono: {{ implode(' · ', $sedeCotizacion['telefonos']) }}</p>
                            @endif
                            @if (filled($sedeCotizacion['direccion'] ?? null))
                                <p>Dirección: {{ $sedeCotizacion['direccion'] }}</p>
                            @endif
                        </div>
                    @endif
                </div>

                @if (filled($sedeCotizacion['qr'] ?? null))
                    <figure class="shrink-0 text-center" data-qr-contacto="sede">
                        <img src="{{ $sedeCotizacion['qr'] }}"
                            alt="Código QR de contacto de {{ $sedeCotizacion['nombre'] }}"
                            class="h-28 w-28" />
                        <figcaption class="mt-1 text-xs text-gray-500">Contacto de la sede</figcaption>
                    </figure>
                @endif
            </div>

            <div id="cotizacion-examenes-root">
                {{-- Contenido inicial visible antes de montar React y sin JavaScript --}}
                <div class="cotizacion-respaldo">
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
                                <tr class="border-b border-borders">
                                    <td class="px-3 py-2 font-mono text-sm">{{ $examen->cup }}</td>
                                    <td class="px-3 py-2">{{ $examen->nombre }}</td>
                                    <td class="px-3 py-2 text-right">1</td>
                                    <td class="px-3 py-2 text-right"><x-moneda :valor="$examen->valor" /></td>
                                    <td class="px-3 py-2 text-right"><x-moneda :valor="$examen->valor" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4" class="px-3 py-3 text-right font-semibold">Total</td>
                                <td class="px-3 py-3 text-right text-lg font-bold">
                                    <x-moneda :valor="$total" />
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <p class="mt-6 text-xs text-gray-500">
                Cotización válida el día de su emisión. Los valores están expresados en pesos colombianos.
            </p>
        </div>
    </div>

    <script type="application/json" id="cotizacion-examenes-data">{!! json_encode($examenesIniciales, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
</x-app-layout>
