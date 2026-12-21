const parseValor = (valor) => {
    if (typeof valor === 'number') return Number.isFinite(valor) ? valor : 0;
    const numero = parseFloat(valor);
    return Number.isFinite(numero) ? numero : 0;
};

const parseCantidad = (cantidad) => {
    const numero = parseInt(cantidad, 10);
    return Number.isFinite(numero) && numero > 0 ? numero : 1;
};

export function calcularTotalesCotizacion(examenes = [], remisiones = []) {
    const subtotalExamenes = (Array.isArray(examenes) ? examenes : []).reduce(
        (suma, examen) => suma + parseCantidad(examen?.cantidad) * parseValor(examen?.valor),
        0,
    );
    const subtotalRemisiones = (Array.isArray(remisiones) ? remisiones : []).reduce(
        (suma, remision) => suma + parseValor(remision?.valor),
        0,
    );

    return {
        subtotalExamenes,
        subtotalRemisiones,
        total: subtotalExamenes + subtotalRemisiones,
    };
}

export function formatearPesos(valor) {
    return '$' + Math.round(parseValor(valor)).toLocaleString('es-CO');
}

export function construirFilasImpresionCotizacion(examenes = [], remisiones = []) {
    const filasExamenes = (Array.isArray(examenes) ? examenes : []).map((examen) => {
        const cantidad = parseCantidad(examen?.cantidad);
        const valorUnitario = parseValor(examen?.valor);
        return {
            nombre: examen?.nombre ?? '',
            cantidad,
            valorUnitario,
            subtotal: cantidad * valorUnitario,
        };
    });

    const filasRemisiones = (Array.isArray(remisiones) ? remisiones : []).map((remision) => {
        const valorUnitario = parseValor(remision?.valor);
        return {
            nombre: remision?.nombre ?? '',
            cantidad: 1,
            valorUnitario,
            subtotal: valorUnitario,
        };
    });

    return [...filasExamenes, ...filasRemisiones];
}
