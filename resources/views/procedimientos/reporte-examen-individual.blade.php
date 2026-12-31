<x-app-layout>
    <x-slot name="title">Reporte · {{ $examen->nombre }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ $examen->nombre }}</h2>
            <a href="{{ route('reportes.examenes') }}" class="rounded-lg border border-borders px-4 py-2 text-text">Volver al índice de exámenes</a>
        </div>
    </x-slot>

    <main class="mx-auto max-w-7xl space-y-4 px-4 py-6">
        <div>
            <p class="text-sm text-titles">Reporte individual de procedimientos asociados a este examen.</p>
        </div>
        <div id="reporte-examen-individual-react" data-config="{{ json_encode([
            'fechaInicio' => $startDate->toDateString(),
            'fechaFin' => $endDate->toDateString(),
            'sedeId' => $validated['sede_id'] ?? ($sede?->id ?? ''),
            'sexo' => $validated['sexo'] ?? '',
            'edad' => $validated['edad'] ?? '',
            'edadDesde' => $validated['edad_desde'] ?? '',
            'edadHasta' => $validated['edad_hasta'] ?? '',
            'sedes' => $sedes->map(fn ($sedeOpcion) => ['id' => $sedeOpcion->id, 'nombre' => $sedeOpcion->nombre])->values(),
            'sexos' => $sexos->map(fn ($sexo) => ['codigo' => $sexo->codigo, 'nombre' => $sexo->nombre])->values(),
            'isAdmin' => auth()->user()->hasRole('admin'),
            'dataUrl' => route('reportes.examenes.show.datos', $examen),
        ]) }}"></div>
    </main>

    @vite(['resources/js/reporteExamenIndividual.jsx'])
</x-app-layout>
