import assert from 'node:assert/strict';
import test from 'node:test';
import { calcularResumenPago } from '../../resources/js/lib/pagoOrden.js';

test('el resumen conserva por separado el descuento, total y abono enviados al servidor', () => {
    assert.deepEqual(calcularResumenPago(70000, 10000, 20000, true, true), {
        descuento: 10000, abono: 20000, total: 60000, saldo: 40000,
        abonoExcede: false, descuentoExcede: false,
    });
});

test('desactivar un ajuste envía cero y recalcula el importe', () => {
    const pago = calcularResumenPago(70000, 10000, 20000, false, false);
    assert.equal(pago.descuento, 0);
    assert.equal(pago.abono, 0);
    assert.equal(pago.total, 70000);
    assert.equal(pago.saldo, 70000);
});

test('compara centavos sin falsos excesos por aritmética de punto flotante', () => {
    const pago = calcularResumenPago(0.3, 0.1, 0.2, true, true);
    assert.equal(pago.total, 0.2);
    assert.equal(pago.saldo, 0);
    assert.equal(pago.abonoExcede, false);
});

test('detecta descuentos superiores al subtotal y abonos superiores al importe descontado', () => {
    assert.equal(calcularResumenPago(100, 101, 0, true, false).descuentoExcede, true);
    assert.equal(calcularResumenPago(100, 30, 80, true, true).abonoExcede, true);
});
