import assert from 'node:assert/strict';
import test from 'node:test';
import { montarAvanceProcedimientos } from '../../resources/js/lib/estadoProcedimiento.js';

function crearFormulario(t, avanzar = '1') {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const boton = new EventTarget();
    const form = new EventTarget();
    let envios = 0;
    form.dataset = { avanzar, url: '/procedimientos/12' };
    form.querySelector = () => boton;
    form.requestSubmit = () => {
        if (form.dispatchEvent(new Event('submit', { cancelable: true }))) envios++;
    };
    montarAvanceProcedimientos({ querySelectorAll: () => [form] });
    const clic = (detail) => {
        const evento = new Event('click');
        evento.detail = detail;
        boton.dispatchEvent(evento);
    };
    return { boton, form, clic, envios: () => envios };
}

test('un clic avanza una sola vez y desactiva el botón durante el envío', (t) => {
    const ui = crearFormulario(t);
    ui.clic(1);
    assert.equal(ui.envios(), 0);
    t.mock.timers.tick(500);
    assert.equal(ui.envios(), 1);
    assert.equal(ui.boton.disabled, true);
    ui.clic(1);
    ui.form.requestSubmit();
    t.mock.timers.tick(1000);
    assert.equal(ui.envios(), 1);
});

test('el doble clic abre el detalle sin cambiar el estado', (t) => {
    const ui = crearFormulario(t);
    const navegaciones = [];
    const anterior = globalThis.window;
    globalThis.window = { location: { assign: (url) => navegaciones.push(url) } };
    t.after(() => {
        if (anterior === undefined) delete globalThis.window;
        else globalThis.window = anterior;
    });
    ui.clic(1);
    t.mock.timers.tick(200);
    ui.clic(2);
    ui.boton.dispatchEvent(new Event('dblclick'));
    t.mock.timers.tick(1000);
    assert.equal(ui.envios(), 0);
    assert.deepEqual(navegaciones, ['/procedimientos/12']);
});

test('el teclado avanza inmediatamente', (t) => {
    const ui = crearFormulario(t);
    ui.clic(0);
    assert.equal(ui.envios(), 1);
});

test('los estados finales o bloqueados no se envían al hacer clic o usar el teclado', (t) => {
    const ui = crearFormulario(t, '0');
    ui.clic(1);
    ui.clic(0);
    ui.form.requestSubmit();
    t.mock.timers.tick(1000);
    assert.equal(ui.envios(), 0);
});
