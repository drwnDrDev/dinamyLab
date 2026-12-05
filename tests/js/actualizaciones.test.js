import test from 'node:test';
import assert from 'node:assert/strict';
import { ejecutarPasos } from '../../resources/js/lib/actualizaciones.js';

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
