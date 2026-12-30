<x-app-layout>
    <x-slot name="title">Editar resolución</x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Editar resolución</h2>
    </x-slot>
    <x-canva>
        @include('resoluciones.form', [
            'action' => route('resoluciones.update', $resolucion),
            'method' => 'PUT',
            'submitLabel' => 'Guardar cambios',
        ])
    </x-canva>
</x-app-layout>
