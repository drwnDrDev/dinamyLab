export async function cargarResumenDashboard(element, fetcher = fetch) {
    const status = element.querySelector('[data-dashboard-status]');
    const retry = element.querySelector('[data-dashboard-retry]');
    const content = element.querySelector('[data-dashboard-content]');
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 30000);

    element.setAttribute('aria-busy', 'true');
    status.hidden = false;
    status.textContent = 'Cargando estadísticas…';
    retry.hidden = true;

    try {
        const response = await fetcher(element.dataset.url, {
            credentials: 'same-origin',
            headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            cache: 'no-store',
            redirect: 'error',
            signal: controller.signal,
        });
        if (!response.ok) throw new Error('No se pudo cargar el resumen');
        content.innerHTML = await response.text();
        status.hidden = true;
    } catch {
        status.textContent = 'No se pudieron cargar las estadísticas. Puedes reintentar y seguir consultando las órdenes.';
        retry.hidden = false;
    } finally {
        clearTimeout(timeout);
        element.setAttribute('aria-busy', 'false');
    }
}

export function montarResumenDashboard(documentRef = document) {
    const element = documentRef.querySelector('[data-dashboard-resumen]');
    if (!element) return;

    element.querySelector('[data-dashboard-retry]').addEventListener('click', () => cargarResumenDashboard(element));
    // Ceder un frame permite pintar primero la página y las órdenes recientes.
    requestAnimationFrame(() => setTimeout(() => cargarResumenDashboard(element), 0));
}
