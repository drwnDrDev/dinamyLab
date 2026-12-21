<x-app-layout>

<x-slot name="header">
    <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        {{ 'Exámenes' }}
    </h2>
</x-slot>
<x-canva>

    <form method="GET" action="{{ route('examenes') }}" class="py-3">
        <label class="flex flex-col min-w-40 h-12 w-full">
            <div class="flex w-full flex-1 items-stretch rounded-xl h-full">
                <div
                    class="text-titles flex border-none bg-secondary items-center justify-center pl-4 rounded-l-xl border-r-0"
                    data-icon="MagnifyingGlass"
                    data-size="24px"
                    data-weight="regular">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24px" height="24px" fill="currentColor" viewBox="0 0 256 256">
                        <path
                            d="M229.66,218.34l-50.07-50.06a88.11,88.11,0,1,0-11.31,11.31l50.06,50.07a8,8,0,0,0,11.32-11.32ZM40,112a72,72,0,1,1,72,72A72.08,72.08,0,0,1,40,112Z"></path>
                    </svg>
                </div>
                <input
                    name="busqueda"
                    value="{{ request('busqueda') }}"
                    placeholder="Buscar por nombre, CUP o descripción"
                    class="form-input flex w-full min-w-0 flex-1 resize-none overflow-hidden rounded-xl text-text focus:outline-0 focus:ring-0 border-none bg-secondary focus:border-none h-full placeholder:text-titles px-4 rounded-l-none border-l-0 pl-2 text-base font-normal leading-normal"
                    />
            </div>
        </label>
        <div class="mt-3 flex flex-wrap gap-3">
            <label class="sr-only" for="sexo">Filtrar por sexo</label>
            <select id="sexo" name="sexo" class="rounded-lg border-borders bg-background text-text">
                <option value="">Todos los sexos</option>
                <option value="M" @selected(request('sexo') === 'M')>Masculino</option>
                <option value="F" @selected(request('sexo') === 'F')>Femenino</option>
                <option value="A" @selected(request('sexo') === 'A')>Todos</option>
            </select>
            <button type="submit" class="rounded-lg bg-primary px-4 py-2 text-white">Buscar</button>
            <a href="{{ route('examenes') }}" class="rounded-lg border border-borders px-4 py-2 text-text">Limpiar</a>
        </div>
    </form>

    <h2 class="text-text text-2xl font-bold leading-tight tracking-[-0.015em] px-4 pb-3 pt-5">Exámenes</h2>
    <form method="GET" action="{{ route('examenes.cotizacion') }}">
        <div class="my-3 flex overflow-hidden rounded-xl border border-borders bg-background">
            <div class="flex w-full flex-col">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-borders px-4 py-3">
                    <div class="flex items-center gap-2">
                        <span class="text-text text-base font-semibold">Exámenes</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="submit"
                            class="flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white hover:bg-titles">
                            Cotizar seleccionados
                        </button>
                        <a href=""
                            class="btn btn-primary flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24px" height="24px" fill="currentColor"
                                viewBox="0 0 256 256">
                                <path
                                    d="M224,128a96,96,0,1,1-96-96A96.11,96.11,0,0,1,224,128Zm-16,0a80,80,0,1,0-80,80A80.09,80.09,0,0,0,208,128Z"></path>
                                <path
                                    d="M136,88a8,8,0,0,1-8-8V72a8,8,0,0,1,16,0v8A8,8,0,0,1,136,88Zm32.49-16.49a8.06,8.06,0,0,1-5.66-2.34l-5.66-5.66a8.06,8.06,0,1,1,11.32-11.32l5.66,5.66a8.06,8.06,0,0,1-5.66,13.66ZM88.49 104.49a8 8 0 01-11.32 11.32l-5.66-5.66a8 8 0 0111.32-11.32l5.66 5.66A7.94 7.94 0 0188.49 104.49ZM128 144a8 8 0 01-8 8H112a8 8 0 010-16h8A8 8 0 01128 144Zm64-16a8 8 0 01-16 0V120a8 8 0 0116 0v8Z"></path>
                            </svg>
                            Crear examen
                        </a>
                    </div>
                </div>
                @if ($errors->any())
                    <div role="alert" class="border-b border-borders px-4 py-3 text-sm text-red-600">
                        {{ $errors->first() }}
                    </div>
                @endif
                <div class="flex flex-col gap-2 px-4 py-3">
                    @if ($examenes->isEmpty())
                        <div class="text-text text-base font-normal">No se encontraron exámenes.</div>
                    @else
                        <table class="w-full table-auto">
                            <thead>
                                <tr class="text-left">
                                    <th class="px-4 py-2 text-text font-semibold">
                                        <input type="checkbox" id="seleccionar-todos-examenes" aria-label="Seleccionar todos los exámenes">
                                    </th>
                                    <th class="px-4 py-2 text-text font-semibold">CUP</th>
                                    <th class="px-4 py-2 text-text font-semibold">Nombre</th>
                                    <th class="px-4 py-2 text-text font-semibold">Descripcion</th>
                                    <th class="px-4 py-2 text-right text-text font-semibold">Valor</th>
                                    <th class="px-4 py-2 text-text font-semibold">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($examenes as $examen)
                                    @switch($examen->sexo_aplicable)
                                        @case('M')
                                            @php $bg = 'bg-blue-100'; @endphp
                                            @break
                                        @case('F')
                                            @php $bg = 'bg-pink-100'; @endphp
                                            @break
                                        @default
                                            @php $bg = 'bg-yellow-100'; @endphp
                                    @endswitch

                                    <tr class="border-b border-borders {{ $bg }}">
                                        <td class="px-4 py-2">
                                            <input type="checkbox" name="examenes[]" value="{{ $examen->id }}"
                                                aria-label="Seleccionar {{ $examen->nombre }}">
                                        </td>
                                        <td class="px-4 py-2">{{ $examen->cup }}</td>
                                        <td class="px-4 py-2">{{ $examen->nombre }}</td>
                                        <td class="px-4 py-2">{{ $examen->descripcion }}</td>
                                        <td class="px-4 py-2 text-right"><x-moneda :valor="$examen->valor" /></td>
                                        <td class="px-4 py-2">
                                            <a href="{{ route('examenes.show', $examen->id) }}"
                                                class="text-primary hover:underline">Ver</a>
                                            |
                                            <a href="{{ route('examenes.cotizacion', ['examenes' => [$examen->id]]) }}"
                                                class="text-primary hover:underline">Cotizar</a>
                                            |
                                            <a href=""
                                                class="text-secondary hover:underline">Editar</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </div>
        </div>
    </form>

    <script>
        const seleccionarTodos = document.getElementById('seleccionar-todos-examenes');
        if (seleccionarTodos) {
            seleccionarTodos.addEventListener('change', () => {
                document.querySelectorAll('input[name="examenes[]"]').forEach(checkbox => {
                    checkbox.checked = seleccionarTodos.checked;
                });
            });
        }
    </script>

    <h2 class="text-text text-2xl font-bold leading-tight tracking-[-0.015em] px-4 pb-3 pt-5">Remisiones actuales</h2>
    <div class="my-3 overflow-hidden rounded-xl border border-borders bg-background">
        <div class="flex flex-col">
            <div class="flex items-center justify-between border-b border-borders px-4 py-3">
                <span class="text-text text-base font-semibold">Remisiones con precio</span>
                <span class="text-sm text-gray-500">{{ $remisiones->count() }} en el catálogo</span>
            </div>
            <div class="px-4 py-3">
                @if ($remisiones->isEmpty())
                    <div class="text-text text-base font-normal">Aún no hay remisiones con precio registrado.</div>
                @else
                    <div class="max-h-96 overflow-auto">
                        <table class="w-full table-auto">
                            <thead class="sticky top-0 bg-background">
                                <tr class="text-left">
                                    <th class="px-4 py-2 text-text font-semibold">CUP</th>
                                    <th class="px-4 py-2 text-text font-semibold">Remisión</th>
                                    <th class="px-4 py-2 text-text font-semibold">IPS / precio</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($remisiones as $remision)
                                    <tr class="border-b border-borders align-top">
                                        <td class="px-4 py-2 font-mono text-sm">{{ $remision->cup }}</td>
                                        <td class="px-4 py-2">{{ $remision->nombre }}</td>
                                        <td class="px-4 py-2">
                                            <ul class="space-y-1">
                                                @foreach ($remision->valores as $valor)
                                                    <li class="flex flex-wrap items-center justify-between gap-4">
                                                        <span>{{ $valor->ipsExterna?->nombre ?? 'Sin IPS' }}</span>
                                                        <x-moneda :valor="$valor->precio" class="font-semibold" />
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-canva>
{{ $examenes->links() }}
</x-app-layout>
