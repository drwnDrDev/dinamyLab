@props(['active'])

<svg {{ $attributes->merge(['class' => 'fill-current ' . ($active ? 'w-8' : 'w-6') . ' h-auto aspect-square']) }}
    xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960">
    <path d="M320-240h320v-80H320v80Zm0-160h320v-80H320v80Zm-120 320q-33 0-56.5-23.5T120-160v-640q0-33 23.5-56.5T200-880h560q33 0 56.5 23.5T840-800v640q0 33-23.5 56.5T760-80H200Zm0-80h560v-640H200v640Zm0 0v-640 640Z"/>
</svg>
