<x-app-layout>
    <x-slot name="title">Resolución {{ $resolucion->res_facturacion ?: $resolucion->id }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Detalle de resolución</h2>
            <a class="rounded-lg border border-borders px-4 py-2 text-text" href="{{ route('resoluciones.index') }}">Volver al listado</a>
        </div>
    </x-slot>
    <x-canva>
        @if (session('success'))
            <div role="status" class="mb-4 rounded-lg bg-green-100 p-3 text-green-800">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div role="alert" class="mb-4 rounded-lg bg-red-100 p-3 text-red-800">{{ session('error') }}</div>
        @endif

        <section class="max-w-3xl space-y-3 rounded-xl border border-borders bg-background p-6">
            <p><strong>Sede:</strong> {{ $resolucion->uso instanceof \App\Models\Sede ? $resolucion->uso->nombre : 'Sin sede' }}</p>
            <p><strong>Prefijo:</strong> {{ $resolucion->prefijo ?: '—' }}</p>
            <p><strong>Número de resolución DIAN:</strong> {{ $resolucion->res_facturacion ?: '—' }}</p>
            <p><strong>Rango autorizado:</strong> {{ $resolucion->incio_facturacion ?? '—' }} – {{ $resolucion->fin_facturacion ?? '—' }}</p>
            <p><strong>Vigencia:</strong>
                {{ $resolucion->fecha_inicio?->format('d/m/Y') ?? '—' }}
                a {{ $resolucion->fecha_fin?->format('d/m/Y') ?? '—' }}
            </p>
            <p><strong>Estado:</strong> {{ $resolucion->activa ? 'Activa' : 'Inactiva' }}</p>
            <p><strong>Facturas asociadas:</strong> {{ $resolucion->facturas_count }}</p>
            <div class="flex flex-wrap gap-3 pt-3">
                <x-primary-button href="{{ route('resoluciones.edit', $resolucion) }}">Editar</x-primary-button>
                <form action="{{ route('resoluciones.destroy', $resolucion) }}" method="POST"
                    onsubmit="return confirm('¿Eliminar esta resolución?')">
                    @csrf
                    @method('DELETE')
                    <x-danger-button type="submit" :disabled="$resolucion->facturas_count > 0">Eliminar</x-danger-button>
                </form>
            </div>
            @if ($resolucion->facturas_count > 0)
                <p class="text-sm text-gray-600">No se puede eliminar porque ya tiene facturas asociadas.</p>
            @endif
        </section>
    </x-canva>
</x-app-layout>
