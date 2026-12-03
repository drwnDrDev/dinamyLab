<x-app-layout>
    <x-slot name="title">Búsqueda avanzada</x-slot>
    <x-index.page>
        <x-index.header title="Búsqueda avanzada" subtitle="Busque pacientes por uno o varios campos." />

        <section class="surface p-4 sm:p-6">
            <form action="{{ route('search') }}" method="GET" class="space-y-5">
                <input type="hidden" name="avanzada" value="1">
                @if ($error)
                    <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $error }}</p>
                @endif
                <p class="text-sm text-muted dark:text-slate-400">Puede escribir parte del dato. Si completa varios campos, el paciente debe coincidir con todos.</p>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ([
                        'name' => ['Nombres o apellidos', 'Ej. Biviana Pérez'],
                        'document_number' => ['Número de documento', 'Número completo o parcial'],
                        'email' => ['Correo electrónico', 'Correo completo o parcial'],
                        'phone' => ['Teléfono', 'Ej. 300 123 4567'],
                        'address' => ['Dirección', 'Parte de la dirección'],
                    ] as $campo => [$etiqueta, $ejemplo])
                        <div>
                            <x-input-label :for="'avanzada-'.$campo" :value="$etiqueta" />
                            <x-text-input :id="'avanzada-'.$campo" :name="$campo" type="text"
                                :value="old($campo, $filtros[$campo] ?? '')" :placeholder="$ejemplo"
                                :maxlength="$campo === 'phone' ? 30 : ($campo === 'document_number' ? 50 : ($campo === 'name' ? 100 : 255))"
                                class="mt-1 block w-full" />
                            <x-input-error :messages="$errors->get($campo)" class="mt-2" />
                        </div>
                    @endforeach
                </div>
                <fieldset class="rounded-lg border border-borders p-4 dark:border-slate-700">
                    <legend class="px-1 text-sm font-semibold">Buscar en un nombre o apellido específico</legend>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach (['primer_nombre' => 'Primer nombre', 'segundo_nombre' => 'Segundo nombre', 'primer_apellido' => 'Primer apellido', 'segundo_apellido' => 'Segundo apellido'] as $campo => $etiqueta)
                            <div>
                                <x-input-label :for="'avanzada-'.$campo" :value="$etiqueta" />
                                <x-text-input :id="'avanzada-'.$campo" :name="$campo" type="text" maxlength="100"
                                    :value="old($campo, $filtros[$campo] ?? '')" class="mt-1 block w-full" />
                                <x-input-error :messages="$errors->get($campo)" class="mt-2" />
                            </div>
                        @endforeach
                    </div>
                </fieldset>
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div class="max-w-xl space-y-1">
                        <x-input-label for="avanzada-modo" value="Coincidencia de nombres y apellidos" />
                        <select id="avanzada-modo" name="modo" class="rounded-md border-borders dark:border-slate-700 dark:bg-slate-900">
                            <option value="aproximada" @selected(old('modo', $filtros['modo']) === 'aproximada')>Incluir nombres similares</option>
                            <option value="literal" @selected(old('modo', $filtros['modo']) === 'literal')>Solo coincidencias literales</option>
                        </select>
                        <p class="text-xs text-muted dark:text-slate-400">Ignora tildes y mayúsculas. Los nombres similares incluyen pequeñas diferencias de escritura, como Biviana, Viviana o Viivana. Los demás campos buscan el texto ingresado.</p>
                        <x-input-error :messages="$errors->get('modo')" class="mt-2" />
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ route('search') }}" class="btn btn-secondary">Limpiar</a>
                        <button type="submit" class="btn btn-primary">Buscar</button>
                    </div>
                </div>
            </form>
        </section>

        @if ($results !== null)
            <section class="surface" aria-label="Resultados de búsqueda">
                <div class="border-b border-borders/70 px-4 py-3 dark:border-slate-800">
                    <h2 class="text-base font-semibold">{{ $results->total() }} {{ $results->total() === 1 ? 'paciente encontrado' : 'pacientes encontrados' }}</h2>
                    <p class="text-xs text-muted dark:text-slate-400">Las coincidencias literales aparecen primero. Abra la ficha para consultar los datos del paciente.</p>
                </div>
                <x-index.table class="min-w-[760px]">
                    <x-slot name="head">
                        <th scope="col">Paciente</th>
                        <th scope="col">Documento</th>
                        <th scope="col">Contacto</th>
                        <th scope="col">Dirección</th>
                        <th scope="col">Coincidencia</th>
                    </x-slot>
                    @forelse ($results as $paciente)
                        <tr>
                            <td><a href="{{ route('personas.show', $paciente) }}" class="font-semibold text-primary-strong hover:underline dark:text-cyan-300">{{ $paciente->nombreCompleto() }}</a></td>
                            <td class="tabular-nums">{{ $paciente->tipo_documento?->cod_rips }} {{ $paciente->numero_documento }}</td>
                            <td>
                                <span class="block">{{ $paciente->email?->email }}</span>
                                <span class="cell-sub">{{ $paciente->telefonos->pluck('numero')->implode(' · ') }}</span>
                            </td>
                            <td>{{ $paciente->direccion?->direccion }}</td>
                            <td>
                                @if ($paciente->coincidencia_aproximada)
                                    <x-status-badge tone="info">Nombre similar</x-status-badge>
                                @else
                                    <x-status-badge tone="success">Coincidencia literal</x-status-badge>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <x-index.empty-row colspan="5">No se encontraron pacientes con estos criterios.</x-index.empty-row>
                    @endforelse
                </x-index.table>
                <x-index.pagination :paginator="$results" />
            </section>
        @endif
    </x-index.page>
</x-app-layout>
