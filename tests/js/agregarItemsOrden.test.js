import assert from 'node:assert/strict';
import test, { before, after } from 'node:test';
import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { createServer } from 'vite';

let servidor;
let AgregarItemsOrden;
let TablaExamenes;

before(async () => {
    servidor = await createServer({ configFile: false, server: { middlewareMode: true }, logLevel: 'error' });
    ({ default: AgregarItemsOrden } = await servidor.ssrLoadModule('/resources/js/components/AgregarItemsOrden.jsx'));
    ({ default: TablaExamenes } = await servidor.ssrLoadModule('/resources/js/components/TablaExamenes.jsx'));
});

after(async () => servidor?.close());

const datos = {
    persona: { sexo: 'F' },
    catalogo_examenes: [{ id: 12, nombre: 'Hemograma', cup: '902210', valor: 20000 }],
    examenes_existentes: [{ id: 11, nombre: 'Glucosa' }],
    remisiones_existentes: [{ cup: '903895', nombre: 'Creatinina' }],
    examenes_nuevos: [{ id: '12', cantidad: '2' }],
    nuevas_remisiones: [{
        cup: '901101', nombre: 'Baciloscopía', valor_remision_id: 5,
        ips_externa_id: 3, destino: 'IPS externa', valor: 25000,
    }],
};

test('editar ofrece los selectores de creación y envía las selecciones con el formulario de edición', () => {
    const html = renderToStaticMarkup(React.createElement(AgregarItemsOrden, { datos, formId: 'editar-orden' }));
    assert.match(html, /Agregar examen/);
    assert.match(html, /Agregar remisión/);
    assert.match(html, /Hemograma/);
    assert.match(html, /Baciloscopía/);
    assert.match(html, /form="editar-orden" name="examenes_nuevos\[0\]\[id\]" value="12"/);
    assert.match(html, /form="editar-orden" name="examenes_nuevos\[0\]\[cantidad\]" value="2"/);
    assert.match(html, /form="editar-orden" name="nuevas_remisiones\[0\]\[valor_remision_id\]" value="5"/);
    assert.match(html, /form="editar-orden" name="nuevas_remisiones\[0\]\[valor\]" value="25000"/);
    assert.doesNotMatch(html, /Subtotal exámenes|Ajustes|input-abono/);
    assert.doesNotMatch(html, /Glucosa|Creatinina/);
});

test('sin nuevas selecciones no reenvía los elementos que ya estaban en la orden', () => {
    const html = renderToStaticMarkup(React.createElement(AgregarItemsOrden, {
        datos: { ...datos, examenes_nuevos: [], nuevas_remisiones: [] }, formId: 'editar-orden',
    }));
    assert.match(html, /No hay exámenes ni remisiones nuevos para agregar/);
    assert.doesNotMatch(html, /name="examenes_nuevos|name="nuevas_remisiones/);
});

test('volver al paso de exámenes recupera descuento y abono guardados en el formulario', () => {
    const html = renderToStaticMarkup(React.createElement(TablaExamenes, {
        examenes: [{ id: 12, nombre: 'Hemograma', valor: 20000, cantidad: 2 }],
        remisiones: [{ valor: 30000 }],
        descuentoInicial: 10000,
        abonoInicial: 20000,
        onChangeValores() {},
    }));
    assert.match(html, /id="input-descuento"[^>]*value="10000"/);
    assert.match(html, /id="input-abono"[^>]*value="20000"/);
    assert.match(html, /60\.000/);
    assert.match(html, /40\.000/);
});
