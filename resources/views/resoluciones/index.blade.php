<x-app-layout>
    <x-slot name="title">Resoluciones de facturación</x-slot>

    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Resoluciones de facturación</h2>
            <x-primary-button href="{{ route('resoluciones.create') }}">Nueva resolución</x-primary-button>
        </div>
    </x-slot>

    <x-canva>
        @if (session('success'))
            <div role="status" class="mb-4 rounded-lg bg-green-100 p-3 text-green-800">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div role="alert" class="mb-4 rounded-lg bg-red-100 p-3 text-red-800">{{ session('error') }}</div>
        @endif

        <div class="my-3 overflow-x-auto rounded-xl border border-borders bg-background">
            <table class="w-full">
                <thead>
                    <tr class="bg-background text-left">
                        <th class="px-4 py-3 text-text">Sede</th>
                        <th class="px-4 py-3 text-text">Prefijo</th>
                        <th class="px-4 py-3 text-text">Resolución DIAN</th>
                        <th class="px-4 py-3 text-text">Rango autorizado</th>
                        <th class="px-4 py-3 text-text">Vigencia</th>
                        <th class="px-4 py-3 text-text">Estado</th>
                        <th class="px-4 py-3 text-text">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($resoluciones as $resolucion)
                        <tr class="border-t border-borders">
                            <td class="px-4 py-3">{{ $resolucion->uso instanceof \App\Models\Sede ? $resolucion->uso->nombre : 'Sin sede' }}</td>
                            <td class="px-4 py-3">{{ $resolucion->prefijo ?: '—' }}</td>
                            <td class="px-4 py-3">{{ $resolucion->res_facturacion ?: '—' }}</td>
                            <td class="px-4 py-3">{{ $resolucion->incio_facturacion ?? '—' }} – {{ $resolucion->fin_facturacion ?? '—' }}</td>
                            <td class="px-4 py-3">
                                {{ $resolucion->fecha_inicio?->format('d/m/Y') ?? '—' }}
                                a {{ $resolucion->fecha_fin?->format('d/m/Y') ?? '—' }}
                            </td>
                            <td class="px-4 py-3">{{ $resolucion->activa ? 'Activa' : 'Inactiva' }}</td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-3">
                                    <a class="text-blue-600 hover:underline" href="{{ route('resoluciones.show', $resolucion) }}">Ver</a>
                                    <a class="text-blue-600 hover:underline" href="{{ route('resoluciones.edit', $resolucion) }}">Editar</a>
                                    <form action="{{ route('resoluciones.destroy', $resolucion) }}" method="POST"
                                        onsubmit="return confirm('¿Eliminar esta resolución?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="text-red-600 hover:underline" type="submit">Eliminar</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-6 text-center text-text">Aún no hay resoluciones registradas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $resoluciones->links() }}
    </x-canva>
</x-app-layout>
