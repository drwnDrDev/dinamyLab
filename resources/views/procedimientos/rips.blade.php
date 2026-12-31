<x-app-layout >
    <x-slot name="title">
        {{ 'Reportes médicos' }}
    </x-slot>
<x-slot name="header" >
    <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        {{ 'Reportes médicos' }}
    </h2>
</x-slot>
<nav class="mx-auto flex max-w-7xl justify-end px-4 pt-4" aria-label="Secciones de reportes">
    <a href="{{ route('reportes.cuv.index') }}" class="btn btn-secondary">CUV, facturas y RIPS →</a>
</nav>
<div class="max-w-7xl mx-auto flex items-center justify-between py-4">

<div class="w-full md:w-1/2 grid sm:grid-cols-2 justify-center p-3 mx-auto bg-white rounded-lg border border-gray-200 shadow-md print:hidden">
    <form method="GET" action="{{ route('reportes') }}" class="col-span-2 flex flex-wrap gap-6 justify-center bg-slate-200 bg-opacity-80 p-8">
    <div>
        <x-input-label for="fecha_inicio" :value="'Fecha de inicio'" />
        <x-date-input name="fecha_inicio" id="fecha_inicio" />
    </div>
    <div>
        <x-input-label for="fecha_fin" :value="'Fecha de fin'" />
        <x-date-input name="fecha_fin" id="fecha_fin" />
    </div>
    <x-primary-button class="bg-cyan-600 h-10 self-end">{{'Filtrar'}}</x-primary-button>
</form>
    <h2 class="font-semibold text-xl col-span-2 flex flex-col md:flex-row justify-center items-end gap-3 text-text leading-tight print:hidden">
 {{ $startDate }} - {{ $endDate }}
    </h2>
    <p class="col-span-2 text-center"><a href="{{ route('reportes.examenes') }}" class="font-semibold text-cyan-700 underline">Abrir reporte individual por examen</a></p>
@foreach($procedimientos as $procedimiento)
    <div class="w-11/12 flex justify-between items-center border-b border-borders py-2">
        <div>
            <p class="text-lg font-bold leading-tight tracking-[-0.015em]">{{ $procedimiento->examen->nombre }}</p>
            <p class="text-titles">Total Procedimientos: {{ $procedimiento->total_procedimientos }}</p>
        </div>
    </div>
@endforeach

</div>
<section class="w-full md:w-2/5 mx-auto grid items-start bg-white rounded-lg border border-gray-200 shadow-md print:hidden">
<div class="bg-rips-cargador bg-cover bg-no-repeat bg-center bg-opacity-25 p-4 rounded-t-lg">
    <h2 class="font-semibold text-xl flex flex-col md:flex-row justify-center items-end gap-3 bg-slate-500 bg-opacity-80 rounded-t-xl text-white leading-tight print:hidden">
        RIPS
    </h2>


 <form action="{{route('descargar.rips')}}" class="p-8 flex flex-wrap gap-6 justify-center bg-slate-200 bg-opacity-80" method="POST">
    @csrf
    @if($errors->any())
        <div role="alert" aria-labelledby="rips-errores-titulo" class="w-full rounded-md border border-red-300 bg-red-50 p-4 text-sm text-red-800">
            <p id="rips-errores-titulo" class="font-semibold">No se pudo generar el RIPS</p>
            <ul class="mt-2 list-disc space-y-2 pl-5">
                @foreach($errors->messages() as $campoError => $mensajesError)
                    @foreach($mensajesError as $mensajeError)
                        <li>
                            {{ $mensajeError }}
                            @can('ver_procedimiento')
                                @if(preg_match('/^procedimientos\.(\d+)\.empleado_id$/', $campoError, $coincidenciaError))
                                    <a href="{{ route('procedimientos.show', $coincidenciaError[1]) }}" class="font-semibold underline">Revisar procedimiento</a>
                                @endif
                            @endcan
                        </li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    @endif
    <div class="form-group w-full">
        <x-input-label for="sede_id" :value="'Sedes'" />
        <select name="sede_id" id="sede_id" class="block mt-1 w-full border-gray-300 focus:border-violet-500 focus:ring-violet-500 rounded-md shadow-sm">
            @php($sedeActivaId = old('sede_id', session('sede')?->id))
            @foreach($sedes as $sede)
                <option value="{{$sede->id}}" @selected($sede->id == $sedeActivaId)>{{$sede->nombre}}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('sede_id')" class="mt-2" />
    </div>
    <div class="form-group w-full">
        <x-input-label for="numero_factura" :value="'Número de factura'" />
        <x-text-input name="numero_factura" id="numero_factura" type="text" :value="old('numero_factura')"
            maxlength="20" pattern="[A-Za-z0-9]+" placeholder="Automático al generar" aria-describedby="ayuda_numero_factura" class="block mt-1 w-full uppercase" />
        <p id="ayuda_numero_factura" class="mt-2 text-sm text-gray-700">Déjelo vacío para asignar un consecutivo único (año + consecutivo). Si ya tiene número de factura, ingréselo aquí: hasta 20 letras y números. No se permite reutilizarlo en otro envío.</p>
        <x-input-error :messages="$errors->get('numero_factura')" class="mt-2" />
    </div>
    <div class="form-group w-5/12">
        <x-input-label for="fecha_inicio_rips" :value="'Fecha de inicio'" />
        <input type="date" name="fecha_inicio" id="fecha_inicio_rips" value="{{ old('fecha_inicio', $startDate->toDateString()) }}" class="h-8 p-2 border-borders focus:border-primary focus:ring-primary rounded-md">
        <x-input-error :messages="$errors->get('fecha_inicio')" class="mt-2" />
    </div>
    <div class="form-group w-5/12">
        <x-input-label for="fecha_fin_rips" :value="'Fecha de finalización'" />
        <input type="date" name="fecha_fin" id="fecha_fin_rips" value="{{ old('fecha_fin', $endDate->toDateString()) }}" class="h-8 p-2 border-borders focus:border-primary focus:ring-primary rounded-md">
        <x-input-error :messages="$errors->get('fecha_fin')" class="mt-2" />
    </div>

    <x-primary-button class="bg-violet-600 h-10">{{'Generar reporte'}}</x-primary-button>

</form>
</div>
</section>
</div>
</x-app-layout>
