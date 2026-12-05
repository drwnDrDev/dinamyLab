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

export async function pedirEstado(url, datos, { fetchImpl = globalThis.fetch, token = '', espera = datos ? 45000 : 10000 } = {}) {
    const control = typeof AbortController === 'function' ? new AbortController() : null;
    let reloj;
    const peticion = async () => {
        const respuesta = await fetchImpl(url, {
            method: datos ? 'POST' : 'GET', credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
            body: datos ? JSON.stringify(datos) : undefined,
            signal: control?.signal,
        });
        if (respuesta.status === 401 || respuesta.status === 419) throw new Error('La sesión caducó. Recargue la página e ingrese nuevamente.');
        if (respuesta.status === 403) throw new Error('No tiene permiso para administrar las actualizaciones.');
        const resultado = await respuesta.json().catch(() => {
            throw new Error('El servidor devolvió una página en vez del estado. Recargue esta pantalla y use los formularios por pasos.');
        });
        if (!respuesta.ok) throw new Error(resultado.message || 'No se pudo completar la petición.');
        if (!resultado || !Array.isArray(resultado.pasos)) throw new Error('El servidor no devolvió un estado válido. Recargue esta pantalla para usar el modo por pasos.');
        return resultado;
    };
    try {
        return await Promise.race([
            peticion(),
            new Promise((_, rechazar) => {
                reloj = setTimeout(() => {
                    rechazar(new Error('Se agotó el tiempo de espera de la respuesta. Consulte el estado antes de continuar.'));
                    control?.abort();
                }, espera);
            }),
        ]);
    } finally {
        clearTimeout(reloj);
    }
}

export function montarActualizaciones(raiz = document) {
    const panel = raiz.querySelector('[data-actualizador-web]');
    if (!panel || panel.dataset.montado === '1') return;
    panel.dataset.montado = '1';
    const formulario = panel.querySelector('[data-aplicar-form]');
    const formularioConsulta = panel.querySelector('[data-consultar-form]');
    const aplicar = panel.querySelector('[data-aplicar]');
    const consultar = panel.querySelector('[data-consultar]');
    const mensaje = panel.querySelector('[data-mensaje]');
    const error = panel.querySelector('[data-error]');
    const pasos = panel.querySelector('[data-pasos]');
    const progreso = panel.querySelector('[data-progreso]');
    const etiquetas = { pendiente: 'Pendiente', ejecutando: 'En ejecución', completado: 'Completado', error: 'Error', interrumpido: 'Interrumpido' };
    let estado = null;
    let trabajando = false;
    const pedir = (url, datos) => pedirEstado(url, datos, {
        token: document.querySelector('meta[name="csrf-token"]')?.content || '',
    });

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
        formulario.action = estado.siguiente ? panel.dataset.avanzarUrl : panel.dataset.iniciarUrl;
        formulario.querySelector('[name="ejecucion"]').value = estado.ejecucion || '';
        formulario.querySelector('[name="paso"]').value = estado.siguiente || '';
    }

    async function actualizarEstado(evento) {
        evento?.preventDefault();
        if (trabajando) return;
        error.hidden = true;
        consultar.disabled = true;
        aplicar.disabled = true;
        mensaje.textContent = 'Consultando el estado…';
        try {
            mostrar(await pedir(panel.dataset.estadoUrl));
        } catch (fallo) {
            mensaje.textContent = 'No se pudo consultar el estado. Recargue esta pantalla para continuar por pasos.';
            error.textContent = fallo.message || 'No se pudo consultar el estado.';
            error.hidden = false;
        } finally {
            consultar.disabled = false;
        }
    }

    try {
        const inicial = JSON.parse(panel.querySelector('[data-estado-inicial]').textContent);
        if (!inicial) return;
        mostrar(inicial);
    } catch {
        mensaje.textContent = 'Use los formularios por pasos o recargue la página para consultar el estado.';
        return;
    }

    formularioConsulta.addEventListener('submit', actualizarEstado);
    formulario.addEventListener('submit', async (evento) => {
        evento.preventDefault();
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
            mensaje.textContent = 'La secuencia se detuvo. Consulte el estado antes de continuar.';
            error.textContent = `${fallo.message || 'Se perdió la respuesta del servidor.'} El servidor puede seguir ejecutando el paso. Puede recargar esta pantalla para consultar el avance sin JavaScript.`;
            error.hidden = false;
        } finally {
            trabajando = false;
            consultar.disabled = false;
            // Una respuesta perdida nunca provoca un nuevo POST automático.
            if (error.hidden && estado) mostrar(estado);
        }
    });

}

// Este módulo se carga directamente en el panel, separado del paquete general.
if (typeof document !== 'undefined') montarActualizaciones();
