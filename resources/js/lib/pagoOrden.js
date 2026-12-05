export function calcularResumenPago(subtotal, descuento, abono, descuentoActivo, abonoActivo) {
    const subtotalCentavos = Math.round(Number(subtotal) * 100);
    const descuentoCentavos = descuentoActivo ? Math.round(Number(descuento) * 100) : 0;
    const abonoCentavos = abonoActivo ? Math.round(Number(abono) * 100) : 0;
    const totalCentavos = subtotalCentavos - descuentoCentavos;

    return {
        descuento: descuentoCentavos / 100,
        abono: abonoCentavos / 100,
        total: totalCentavos / 100,
        saldo: (totalCentavos - abonoCentavos) / 100,
        abonoExcede: abonoCentavos > totalCentavos,
        descuentoExcede: descuentoCentavos > subtotalCentavos,
    };
}
