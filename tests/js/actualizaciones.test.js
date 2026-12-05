import test from 'node:test';
import assert from 'node:assert/strict';
import { ejecutarPasos, pedirEstado, montarActualizaciones } from '../../public/js/actualizaciones.js';

const estado = (siguiente, pasos = []) => ({ ejecucion: 'id', siguiente, pasos, bloqueado: false, en_ejecucion: false });

test('las actualizaciones esperan cada respuesta antes de enviar el siguiente paso', async () => {
    const enviados = [];
    let pendiente = false;
    const resultado = await ejecutarPasos({ estado: estado('primero'), avanzar: async (id, paso) => {
        assert.equal(pendiente, false);
        pendiente = true;
        enviados.push(paso);
        await Promise.resolve();
        pendiente = false;
        return estado(paso === 'primero' ? 'segundo' : null);
    } });
    assert.deepEqual(enviados, ['primero', 'segundo']);
    assert.equal(resultado.siguiente, null);
});

test('un error detiene la secuencia sin reintentar la migracion', async () => {
    let enviados = 0;
    await ejecutarPasos({ estado: estado('primero'), avanzar: async () => {
        enviados++;
        return estado('primero', [{ estado: 'error' }]);
    } });
    assert.equal(enviados, 1);
});

test('perder la respuesta no vuelve a enviar el paso automaticamente', async () => {
    let enviados = 0;
    await assert.rejects(ejecutarPasos({ estado: estado('primero'), avanzar: async () => {
        enviados++;
        throw new Error('Respuesta perdida');
    } }), /Respuesta perdida/);
    assert.equal(enviados, 1);
});

test('no envia pasos mientras otra peticion esta ejecutandose o existe un bloqueo', async () => {
    for (const inicial of [{ ...estado('primero'), en_ejecucion: true }, { ...estado('primero'), bloqueado: true }]) {
        await ejecutarPasos({ estado: inicial, avanzar: () => assert.fail('No debe enviar otra petición') });
    }
});

test('una pagina HTML en lugar del JSON produce un error comprensible', async () => {
    await assert.rejects(pedirEstado('/estado', undefined, { fetchImpl: async () => ({
        status: 200, ok: true, json: async () => { throw new SyntaxError('HTML'); },
    }) }), /servidor devolvió una página/);
});

test('la consulta termina con un error si el servidor nunca responde y no se reintenta', async () => {
    let peticiones = 0;
    await assert.rejects(pedirEstado('/estado', undefined, { espera: 5, fetchImpl: () => {
        peticiones++;
        return new Promise(() => {});
    } }), /tiempo de espera/);
    assert.equal(peticiones, 1);
});

test('una sesion vencida no se presenta como un estado valido', async () => {
    await assert.rejects(pedirEstado('/estado', undefined, { fetchImpl: async () => ({ status: 419 }) }), /sesión caducó/);
});

test('el panel usa el estado renderizado por PHP sin hacer una consulta de arranque', () => {
    const elementos = new Map();
    const elemento = (selector) => {
        if (!elementos.has(selector)) elementos.set(selector, {
            value: '', disabled: false, addEventListener() {}, replaceChildren() {},
            querySelector: elemento,
        });
        return elementos.get(selector);
    };
    const panel = { dataset: { iniciarUrl: '/iniciar', avanzarUrl: '/avanzar' }, querySelector: elemento };
    elemento('[data-estado-inicial]').textContent = JSON.stringify({ ...estado(null), ejecucion: null });
    montarActualizaciones({ querySelector: () => panel });
    assert.equal(elemento('[data-aplicar]').disabled, false);
    assert.match(elemento('[data-mensaje]').textContent, /Listo para comprobar/);
    assert.equal(elemento('[data-aplicar-form]').action, '/iniciar');
});

test('un estado inicial ilegible deja los formularios nativos sin interceptar', () => {
    let interceptados = 0;
    const nodos = new Map();
    const elemento = (selector) => {
        if (!nodos.has(selector)) nodos.set(selector, { textContent: '', addEventListener() { interceptados++; } });
        return nodos.get(selector);
    };
    const panel = { dataset: {}, querySelector: elemento };
    elemento('[data-estado-inicial]').textContent = 'JSON incompleto';
    montarActualizaciones({ querySelector: () => panel });
    assert.equal(interceptados, 0);
    assert.match(elemento('[data-mensaje]').textContent, /formularios por pasos/);
});
