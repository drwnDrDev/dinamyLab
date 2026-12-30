<x-app-layout>
  <x-slot name="title">
    Facturación
  </x-slot>
  <x-slot name="header">
    <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Facturación

            @role('admin')
             <x-primary-button class="bg-violet-300" href="{{ route('resoluciones.index') }}">Administrar resoluciones</x-primary-button>
            @endrole
    </h2>
  </x-slot>
  <x-canva>
    <form method="GET" action="{{ route('facturas') }}" class="py-3 flex flex-wrap gap-3">
      <input type="hidden" name="balance_tipo" value="{{ $balanceTipo }}">
      <input type="hidden" name="balance_dia" value="{{ $balanceDia->format('Y-m-d') }}">
      <input type="hidden" name="balance_desde" value="{{ $balanceDesde->format('Y-m-d\\TH:i') }}">
      <input type="hidden" name="balance_hasta" value="{{ $balanceHasta->format('Y-m-d\\TH:i') }}">
      <input type="hidden" name="balance_sede_id" value="{{ request('balance_sede_id') }}">
      <input type="hidden" name="balance_usuario_id" value="{{ request('balance_usuario_id') }}">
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
            placeholder="Número de factura, pagador o documento"
            class="form-input flex w-full min-w-0 flex-1 resize-none overflow-hidden rounded-xl text-text focus:outline-0 focus:ring-0 border-none bg-secondary focus:border-none h-full placeholder:text-titles px-4 rounded-l-none border-l-0 pl-2 text-base font-normal leading-normal"
            />
        </div>
      </label>
      <button type="submit" class="rounded-lg bg-primary px-4 py-2 text-white">Buscar</button>
      <a href="{{ route('facturas') }}" class="rounded-lg border border-borders px-4 py-2 text-text">Limpiar</a>
    </form>

    <h2 class="text-text text-2xl font-bold leading-tight tracking-[-0.015em] px-4 pb-3 pt-5">Facturas recientes</h2>
    <section class="rounded-xl border border-borders bg-background p-4 mb-5">
      <h3 class="text-text text-xl font-bold mb-3">Balance de ingresos · abonos recibidos</h3>
      <form method="GET" action="{{ route('facturas') }}" class="flex flex-wrap items-end gap-3">
        <label class="flex flex-col gap-1">Tipo de filtro
          <select name="balance_tipo" id="balance-tipo" class="rounded-lg border-borders bg-secondary text-text">
            <option value="dia" @selected($balanceTipo === 'dia')>Día específico</option>
            <option value="periodo" @selected($balanceTipo === 'periodo')>Periodo</option>
          </select>
        </label>
        <label id="balance-dia-campo" class="flex flex-col gap-1">Día
          <input type="date" name="balance_dia" value="{{ $balanceDia->format('Y-m-d') }}" class="rounded-lg border-borders bg-secondary text-text">
        </label>
        <label id="balance-desde-campo" class="flex flex-col gap-1">Desde (fecha y hora)
          <input type="datetime-local" name="balance_desde" value="{{ $balanceDesde->format('Y-m-d\\TH:i') }}" class="rounded-lg border-borders bg-secondary text-text">
        </label>
        <label id="balance-hasta-campo" class="flex flex-col gap-1">Hasta (fecha y hora)
          <input type="datetime-local" name="balance_hasta" value="{{ $balanceHasta->format('Y-m-d\\TH:i') }}" class="rounded-lg border-borders bg-secondary text-text">
        </label>
        @if(auth()->user()->hasRole('admin'))
        <label class="flex flex-col gap-1">Sede<select name="balance_sede_id" class="rounded-lg border-borders bg-secondary text-text"><option value="">Todas</option>@foreach($sedes as $sedeOpcion)<option value="{{ $sedeOpcion->id }}" @selected(request('balance_sede_id') == $sedeOpcion->id)>{{ $sedeOpcion->nombre }}</option>@endforeach</select></label>
        @endif
        <label class="flex flex-col gap-1">Usuario<select name="balance_usuario_id" class="rounded-lg border-borders bg-secondary text-text"><option value="">Todos</option>@foreach($usuarios as $usuario)<option value="{{ $usuario->id }}" @selected(request('balance_usuario_id') == $usuario->id)>{{ $usuario->name }}</option>@endforeach</select></label>
        <button class="rounded-lg bg-primary px-4 py-2 text-white" type="submit">Filtrar balance</button>
        <strong class="text-text text-lg">Total: {{ number_format($totalAbonos, 0, ',', '.') }}</strong>
      </form>
      <script>
        (() => {
          const tipo = document.getElementById('balance-tipo');
          const actualizarCampos = () => {
            const esDia = tipo.value === 'dia';
            document.getElementById('balance-dia-campo').hidden = !esDia;
            document.getElementById('balance-desde-campo').hidden = esDia;
            document.getElementById('balance-hasta-campo').hidden = esDia;
          };
          tipo.addEventListener('change', actualizarCampos);
          actualizarCampos();
        })();
      </script>
    </section>
    <div class="my-3 flex overflow-hidden rounded-xl border border-borders bg-background">
      <table class="flex-1">
        <thead>

          <tr class="bg-background">
            <th class="px-4 py-3 text-left text-text w-40 text-sm font-medium leading-normal">Fecha</th>
            <th class="px-4 py-3 text-left text-text w-40 text-sm font-medium leading-normal"># de Factura</th>
            <th class="px-4 py-3 text-left text-text w-60 text-sm font-medium leading-normal">Pagador</th>
            <th class="px-4 py-3 text-left text-text w-60 text-sm font-medium leading-normal">Valor</th>
            <th class="px-4 py-3 text-left text-text w-40 text-sm font-medium leading-normal">Estado</th>
          </tr>
        </thead>
        <tbody>

          @forelse ($facturas as $factura)
          <tr class="border-t border-borders">
            <td class="content-start px-4 py-2 w-40 text-titles text-sm font-normal leading-normal">
              {{ $factura->created_at->format('Y-m-d') }}
            </td>
            <td class="content-start px-4 py-2 w-40 text-titles text-sm font-normal leading-normal">
              <a href="{{ route('facturas.show', $factura) }}" class="text-titles">{{ $factura->numero }}</a>
            </td>
            <td class="content-start px-4 py-2 w-60 text-sm font-normal leading-normal">
              {{ $factura->pagador instanceof \App\Models\Persona ? $factura->pagador->nombreCompleto() : ($factura->pagador->razon_social ?? 'No disponible') }}
            </td>
            <td class="content-start px-4 py-2 w-60 text-sm font-normal leading-normal">{{ number_format($factura->total, 0, ',', '.') }}</td>
            <td class="content-start px-4 py-2 w-40 text-sm font-normal leading-normal">{{ $factura->estado }}</td>
          </tr>
          @empty
          <tr><td colspan="5" class="px-4 py-6 text-center text-text">No se encontraron facturas.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    {{ $facturas->links() }}
  </x-canva>

</x-app-layout>
