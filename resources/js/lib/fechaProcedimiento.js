export function fechaDifiereDeHoy(fecha, hoy = new Date()) {
    if (!fecha) return false;

    const fechaActual = [
        hoy.getFullYear(),
        String(hoy.getMonth() + 1).padStart(2, '0'),
        String(hoy.getDate()).padStart(2, '0'),
    ].join('-');

    return fecha.slice(0, 10) !== fechaActual;
}

export function montarAlertasFechaProcedimiento(raiz = document) {
    raiz.querySelectorAll('[data-fecha-procedimiento]').forEach((input) => {
        const alerta = input.parentElement?.querySelector('[data-alerta-fecha]');
        if (!alerta) return;

        const actualizarAlerta = () => {
            const fechaDifiere = fechaDifiereDeHoy(input.value);
            input.classList.toggle('border-red-600', fechaDifiere);
            input.classList.toggle('bg-red-50', fechaDifiere);
            input.setAttribute('aria-invalid', String(fechaDifiere));
            alerta.hidden = !fechaDifiere;
        };

        input.addEventListener('input', actualizarAlerta);
        input.addEventListener('change', actualizarAlerta);
        actualizarAlerta();
    });
}
