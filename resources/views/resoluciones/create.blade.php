<x-app-layout>
    <x-slot name="title">Nueva resolución</x-slot>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Nueva resolución de facturación</h2>
    </x-slot>
    <x-canva>
        @include('resoluciones.form', [
            'action' => route('resoluciones.store'),
            'method' => 'POST',
            'submitLabel' => 'Crear resolución',
        ])
    </x-canva>
</x-app-layout>
