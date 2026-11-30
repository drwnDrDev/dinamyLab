import assert from 'node:assert/strict';
import test from 'node:test';
import { fechaDifiereDeHoy } from '../../resources/js/lib/fechaProcedimiento.js';

test('detecta cuando la fecha de atención no es el día actual', () => {
    assert.equal(fechaDifiereDeHoy('2026-11-27T08:15', new Date(2026, 10, 28, 10)), true);
});

test('no alerta si la fecha de atención es hoy o está vacía', () => {
    const hoy = new Date(2026, 10, 28, 10);
    assert.equal(fechaDifiereDeHoy('2026-11-28T08:15', hoy), false);
    assert.equal(fechaDifiereDeHoy('', hoy), false);
});
