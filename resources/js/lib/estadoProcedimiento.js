export function montarAvanceProcedimientos(raiz = document) {
    raiz.querySelectorAll('form[data-procedimiento-estado]').forEach((form) => {
        const boton = form.querySelector('[data-estado-boton]');
        let temporizador;
        let enviando = false;

        boton.addEventListener('click', (event) => {
            clearTimeout(temporizador);
            if (enviando || event.detail > 1 || form.dataset.avanzar !== '1') return;

            // El teclado activa inmediatamente; el ratón espera un posible doble clic.
            if (event.detail === 0) {
                form.requestSubmit();
            } else {
                temporizador = setTimeout(() => form.requestSubmit(), 500);
            }
        });

        boton.addEventListener('dblclick', () => {
            clearTimeout(temporizador);
            if (!enviando) window.location.assign(form.dataset.url);
        });

        form.addEventListener('submit', (event) => {
            clearTimeout(temporizador);
            if (enviando || form.dataset.avanzar !== '1') {
                event.preventDefault();
                return;
            }
            enviando = true;
            boton.disabled = true;
        });
    });
}
