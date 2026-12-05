export async function ejecutarPasos({ estado, avanzar, alCambiar = () => {}, alIniciarPaso = () => {} }) {
    while (!estado.en_ejecucion && !estado.bloqueado && estado.siguiente) {
        if (estado.pasos.some((paso) => paso.estado === 'error' || paso.estado === 'interrumpido')) break;
        const siguiente = estado.siguiente;
        alIniciarPaso(siguiente);
        estado = await avanzar(estado.ejecucion, siguiente);
        alCambiar(estado);
        if (estado.pasos.some((paso) => paso.estado === 'error' || paso.estado === 'interrumpido')) break;
        if (estado.siguiente === siguiente) throw new Error('El paso no avanzó. Consulte el estado antes de continuar.');
    }
    return estado;
}

export function montarActualizaciones(raiz = document) {
    const panel = raiz.querySelector('[data-actualizaciones]');
    if (!panel) return;
    const aplicar = panel.querySelector('[data-aplicar]');
    const consultar = panel.querySelector('[data-consultar]');
    const mensaje = panel.querySelector('[data-mensaje]');
    const error = panel.querySelector('[data-error]');
    const pasos = panel.querySelector('[data-pasos]');
    const progreso = panel.querySelector('[data-progreso]');
    const etiquetas = { pendiente: 'Pendiente', ejecutando: 'En ejecución', completado: 'Completado', error: 'Error', interrumpido: 'Interrumpido' };
    let estado = null;
    let trabajando = false;

    async function pedir(url, datos) {
        const respuesta = await fetch(url, {
            method: datos ? 'POST' : 'GET', credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            body: datos ? JSON.stringify(datos) : undefined,
            signal: AbortSignal.timeout(datos ? 45000 : 10000),
        });
        const resultado = await respuesta.json().catch(() => {
            throw new Error('El servidor no devolvió un estado válido. Recargue la página para comprobar la sesión y consultar el avance.');
        });
        if (!respuesta.ok) throw new Error(respuesta.status === 419 ? 'La sesión caducó. Recargue la página e ingrese nuevamente.' : resultado.message || 'No se pudo completar la petición.');
        return resultado;
    }

    function mostrar(nuevoEstado) {
        estado = nuevoEstado;
        pasos.replaceChildren();
        for (const paso of estado.pasos) {
            const fila = document.createElement('li');
            fila.className = 'rounded border border-borders p-3 break-words';
            fila.textContent = `${etiquetas[paso.estado] || paso.estado} · ${paso.nombre}`;
            if (paso.error) {
                const detalle = document.createElement('p');
                detalle.className = 'mt-2 text-red-700';
                detalle.textContent = paso.error;
                fila.append(detalle);
            }
            pasos.append(fila);
        }
        const terminados = estado.pasos.filter((p) => p.estado === 'completado').length;
        progreso.max = Math.max(1, estado.pasos.length);
        progreso.value = terminados;
        mensaje.textContent = estado.en_ejecucion ? 'Hay una petición ejecutándose. Consulte el estado en unos segundos.'
            : estado.bloqueado ? 'La actualización requiere revisar la migración indicada antes de continuar.'
            : estado.completado ? 'Actualización completada.'
            : estado.ejecucion ? `${terminados} de ${estado.pasos.length} pasos completados.`
            : 'Listo para comprobar y aplicar las actualizaciones pendientes.';
        aplicar.textContent = estado.ejecucion && !estado.completado ? 'Reanudar actualización' : 'Aplicar actualizaciones';
        aplicar.disabled = trabajando || estado.en_ejecucion || estado.bloqueado;
    }

    async function actualizarEstado() {
        error.hidden = true;
        try {
            mostrar(await pedir(panel.dataset.estadoUrl));
        } catch (fallo) {
            error.textContent = fallo.message || 'No se pudo consultar el estado.';
            error.hidden = false;
        }
    }

    consultar.addEventListener('click', actualizarEstado);
    aplicar.addEventListener('click', async () => {
        if (trabajando) return;
        trabajando = true;
        aplicar.disabled = true;
        consultar.disabled = true;
        error.hidden = true;
        try {
            const inicio = await pedir(panel.dataset.iniciarUrl, {});
            mostrar(inicio);
            await ejecutarPasos({
                estado: inicio,
                avanzar: (ejecucion, paso) => pedir(panel.dataset.avanzarUrl, { ejecucion, paso }),
                alCambiar: mostrar,
                alIniciarPaso: (paso) => { mensaje.textContent = `Ejecutando: ${paso}`; },
            });
        } catch (fallo) {
            error.textContent = `${fallo.message || 'Se perdió la respuesta del servidor.'} Consulte el estado antes de continuar; el servidor puede seguir ejecutando el paso.`;
            error.hidden = false;
        } finally {
            trabajando = false;
            consultar.disabled = false;
            // Tras perder una respuesta, solo una consulta puede habilitar la reanudación.
            if (error.hidden && estado) mostrar(estado);
        }
    });
    actualizarEstado();
}
