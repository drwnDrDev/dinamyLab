<x-app-layout>
    <x-slot name="title">
       Resultados de Procedimientos
    </x-slot>
    <x-slot name="header">
    </x-slot>
<x-canva>
        <div class="mb-4"><x-solicitar-anulacion :procedimiento="$procedimiento" /></div>
        
  <form action="{{ route('resultados.store', $procedimiento) }}" method="POST">
        <section class="grid grid-cols-2 py-2 border-t-[0.2px] border-b-[0.2px] border-borders w-full">
            <div class="col-span-2 flex gap-2">
                <span class="font-normal ">Paciente: </span>
                <h3 class="text-titles font-normal">{{$procedimiento->orden->paciente->nombreCompleto()}}</h3>
            </div>
            <div class="w-full grid grid-cols-[auto_1fr] gap-x-4 gap-y-0">

                <span class="font-normal ">Identificación: </span>
                <h3 class="text-titles font-light">{{$procedimiento->orden->paciente->tipo_documento->cod_rips}}{{$procedimiento->orden->paciente->numero_documento}}</h3>
                <span class="font-normal ">Sexo: </span>
                <h3 class="text-titles font-light">{{ $procedimiento->orden->paciente->sexo_nombre }} </h3>
                <span class="font-normal ">Edad: </span>
                <h3 class="text-titles font-light">{{$procedimiento->orden->paciente->edad()}}</h3>
            </div>
            <div class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-0">
                <span class="font-normal ">N. de Orden: </span>
                <h3 class="text-titles font-light">{{$procedimiento->orden->numero}}</h3>
                <span class="font-normal ">N. de Procedimiento: </span>
                <h3 class="text-titles font-light">{{ $procedimiento->id }}</h3>
                <span class="font-normal ">Fecha de ingreso: </span>
                <h3 class="text-titles font-light">{{$procedimiento->orden->created_at->format('d-m-Y')}}
                    
                </h3>
            </div>
        </section>

        <div class="mb-4 text-end w-1/2">
            <label class="font-normal" for="fecha_procedimiento">Fecha de atención: </label>
            <input
                type="datetime-local"
                name="fecha_procedimiento"
                id="fecha_procedimiento"
                data-fecha-procedimiento
                aria-describedby="fecha-procedimiento-aviso"
                class="w-full rounded-md border border-gray-300 p-2"
                value="{{ old('fecha_procedimiento', $procedimiento->orden->created_at->format('Y-m-d\TH:i')) }}"
            >
            <p id="fecha-procedimiento-aviso" data-alerta-fecha hidden class="mt-1 text-sm font-medium text-red-700" role="alert">
                La fecha de atención no corresponde al día actual.
            </p>
            <p class="mt-1 text-sm text-gray-500">Si la deja vacía, se usará la fecha y hora al guardar el resultado. La fecha quedará fija después de guardar.</p>
            @error('fecha_procedimiento')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
            @error('resultados')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <h1 class="text-2xl font-bold text-center mb-4 uppercase">{{$procedimiento->examen->nombre}}</h1>

        <div class="header_resultado grid grid-cols-4 gap-2 pl-4 mb-2 border-b border-t border-borders items-center text-titles">
            <h2 class="text-lg font-bold">Parametro</h2>
            <h2 class="text-lg text-end font-bold">Resultado</h2>
            <h2 class="text-lg font-bold">U. Medida</h2>
            <h2 class="text-lg font-bold">Valor de Referencia</h2>
        </div>

            @csrf
            @php
            $lastGroup = null;

            @endphp

            @foreach ($parametros as $parametro)

                @if ($parametro['grupo'] && $parametro['grupo'] !== $lastGroup)
                    <h3 class="pt-4 font-semibold uppercase col-span-full">{{ $parametro['grupo'] }}</h3>
                    @php
                    $lastGroup = $parametro['grupo'];
                    @endphp
                @endif

                <x-parametro-input :parametro="$parametro"/>
            @endforeach
            <div class="col-span-full text-center mt-4">
                <x-primary-button>guardar resultado</x-primary-button>
            </div>
         </form>


    </x-canva>
</x-app-layout>
