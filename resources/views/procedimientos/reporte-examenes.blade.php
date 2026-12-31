<x-app-layout>
    <x-slot name="title">Reporte individual por examen</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Reporte individual por examen</h2>
            <a href="{{ route('reportes') }}" class="rounded-lg border border-borders px-4 py-2 text-text">Volver a reportes</a>
        </div>
    </x-slot>

    <main class="mx-auto max-w-7xl space-y-4 px-4 py-6">
        <p class="text-sm text-titles">Cada examen muestra cuántos procedimientos cumplen con las fechas y características del paciente seleccionadas.</p>
        <div id="reporte-examenes-react" data-config="{{ json_encode([
            'fechaInicio' => $startDate->toDateString(),
            'fechaFin' => $endDate->toDateString(),
            'sedeId' => $validated['sede_id'] ?? ($sede?->id ?? ''),
            'sedes' => $sedes->map(fn ($sedeOpcion) => ['id' => $sedeOpcion->id, 'nombre' => $sedeOpcion->nombre])->values(),
            'sexos' => $sexos->map(fn ($sexo) => ['codigo' => $sexo->codigo, 'nombre' => $sexo->nombre])->values(),
            'isAdmin' => auth()->user()->hasRole('admin'),
            'dataUrl' => route('reportes.examenes.datos'),
            'showUrl' => route('reportes.examenes.show', ['examen' => '__EXAMEN__']),
        ]) }}"></div>
    </main>

    @vite(['resources/js/reportesExamenes.jsx'])
</x-app-layout>
