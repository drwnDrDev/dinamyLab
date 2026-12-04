<?php

use App\Services\SimilitudNombres;

it('normaliza tildes, mayúsculas, espacios y separadores de nombres', function () {
    expect(SimilitudNombres::normalizar("  MARÍA-José O’Connor  "))->toBe('maria jose o connor');
});

it('encuentra variantes fonéticas y errores de escritura', function (string $busqueda, string $nombre) {
    $similitud = new SimilitudNombres;
    expect($similitud->comparar($busqueda, $nombre, true))->not->toBeNull()
        ->and($similitud->comparar($nombre, $busqueda, true))->not->toBeNull()
        ->and($similitud->comparar($busqueda, $nombre, false))->toBeNull();
})->with([
    ['biviana', 'viviana'],
    ['biviana', 'viivana'],
    ['viviana', 'viivana'],
    ['vivana', 'viviana'],
    ['carols', 'carlos'],
    ['hernando', 'ernando'],
]);

it('prioriza nombres literales y evita aproximaciones de términos cortos o ajenos', function () {
    $similitud = new SimilitudNombres;
    expect($similitud->comparar('biviana', 'biviana', true))->toBe(0)
        ->and($similitud->comparar('bivi', 'biviana', true))->toBe(1)
        ->and($similitud->comparar('vian', 'biviana', false))->toBe(2)
        ->and($similitud->comparar('ana', 'eva', true))->toBeNull()
        ->and($similitud->comparar('biviana', 'roberto', true))->toBeNull();
});
