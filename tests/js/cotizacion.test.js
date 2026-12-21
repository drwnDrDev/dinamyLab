import test from 'node:test';
import assert from 'node:assert/strict';
import { calcularTotalesCotizacion, construirFilasImpresionCotizacion, formatearPesos } from '../../resources/js/lib/cotizacion.js';

test('la cotización suma exámenes por cantidad y remisiones por valor', () => {
    const totales = calcularTotalesCotizacion(
        [
            { valor: 45000, cantidad: 2 },
            { valor: '12000', cantidad: '1' },
            { valor: 0, cantidad: 0 },
        ],
        [
            { valor: '25000' },
            { valor: 0 },
        ],
    );

    assert.equal(totales.subtotalExamenes, 102000);
    assert.equal(totales.subtotalRemisiones, 25000);
    assert.equal(totales.total, 127000);
});

test('la cotización tolera listas vacías y valores inválidos', () => {
    assert.deepEqual(calcularTotalesCotizacion(), {
        subtotalExamenes: 0,
        subtotalRemisiones: 0,
        total: 0,
    });
    assert.deepEqual(calcularTotalesCotizacion([{ valor: 'abc' }], [{ valor: null }]), {
        subtotalExamenes: 0,
        subtotalRemisiones: 0,
        total: 0,
    });
});

test('formatea los valores de la cotización en pesos colombianos', () => {
    assert.equal(formatearPesos(127000), '$127.000');
    assert.equal(formatearPesos('45000'), '$45.000');
    assert.equal(formatearPesos(0), '$0');
});

test('la impresión muestra exámenes y remisiones solo con nombre y precio', () => {
    const filas = construirFilasImpresionCotizacion(
        [
            { cup: '902210', nombre: 'Hemograma', valor: 20000, cantidad: 2 },
            { cup: '123456', nombre: 'Glucosa', valor: '8000', cantidad: '1' },
        ],
        [
            { cup: '901101', nombre: 'Baciloscopía', destino: 'IPS externa', categoria: 'Remisión', valor: '25000' },
        ],
    );

    assert.deepEqual(filas, [
        { nombre: 'Hemograma', cantidad: 2, valorUnitario: 20000, subtotal: 40000 },
        { nombre: 'Glucosa', cantidad: 1, valorUnitario: 8000, subtotal: 8000 },
        { nombre: 'Baciloscopía', cantidad: 1, valorUnitario: 25000, subtotal: 25000 },
    ]);
    assert.equal('destino' in filas[2], false);
    assert.equal('categoria' in filas[2], false);
    assert.equal('cup' in filas[2], false);
});
