import assert from 'node:assert/strict';
import test from 'node:test';
import { cargarResumenDashboard } from '../../resources/js/lib/dashboard.js';

function resumen() {
    const nodes = {
        '[data-dashboard-status]': { hidden: false, textContent: '' },
        '[data-dashboard-retry]': { hidden: true },
        '[data-dashboard-content]': { innerHTML: '' },
    };
    return {
        nodes,
        dataset: { url: '/inicio/resumen' },
        querySelector: (selector) => nodes[selector],
        setAttribute(name, value) { this[name] = value; },
    };
}

test('carga el resumen con la sesión y libera el estado de carga', async () => {
    const element = resumen();
    await cargarResumenDashboard(element, async (url, options) => {
        assert.equal(url, '/inicio/resumen');
        assert.equal(options.credentials, 'same-origin');
        assert.equal(options.cache, 'no-store');
        assert.equal(options.redirect, 'error');
        return { ok: true, text: async () => '<p>125 procedimientos</p>' };
    });
    assert.equal(element.nodes['[data-dashboard-content]'].innerHTML, '<p>125 procedimientos</p>');
    assert.equal(element.nodes['[data-dashboard-status]'].hidden, true);
    assert.equal(element['aria-busy'], 'false');
});

test('un error HTTP permite reintentar sin insertar la página de error', async () => {
    const element = resumen();
    await cargarResumenDashboard(element, async () => ({ ok: false }));
    assert.equal(element.nodes['[data-dashboard-content]'].innerHTML, '');
    assert.equal(element.nodes['[data-dashboard-retry]'].hidden, false);
    assert.match(element.nodes['[data-dashboard-status]'].textContent, /seguir consultando las órdenes/);
    assert.equal(element['aria-busy'], 'false');

    await cargarResumenDashboard(element, async () => ({ ok: true, text: async () => '<p>Recuperado</p>' }));
    assert.equal(element.nodes['[data-dashboard-retry]'].hidden, true);
    assert.equal(element.nodes['[data-dashboard-status]'].hidden, true);
    assert.equal(element.nodes['[data-dashboard-content]'].innerHTML, '<p>Recuperado</p>');
});

test('una conexión fallida no deja el dashboard cargando indefinidamente', async () => {
    const element = resumen();
    await cargarResumenDashboard(element, async () => { throw new TypeError('Sin conexión'); });
    assert.equal(element['aria-busy'], 'false');
    assert.equal(element.nodes['[data-dashboard-retry]'].hidden, false);
});

test('cancela un resumen que tarda más de treinta segundos', async (context) => {
    context.mock.timers.enable({ apis: ['setTimeout'] });
    const element = resumen();
    const pending = cargarResumenDashboard(element, async (url, { signal }) => new Promise((resolve, reject) => {
        signal.addEventListener('abort', () => reject(signal.reason));
    }));
    context.mock.timers.tick(30000);
    await pending;
    assert.equal(element['aria-busy'], 'false');
    assert.equal(element.nodes['[data-dashboard-retry]'].hidden, false);
});
