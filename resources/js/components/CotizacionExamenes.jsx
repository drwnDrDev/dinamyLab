import React, { useMemo, useState } from 'react';
import DatosExamenes from './DatosExamenes';
import {
    calcularTotalesCotizacion,
    construirFilasImpresionCotizacion,
    formatearPesos,
} from '../lib/cotizacion';

export default function CotizacionExamenes({ examenesIniciales = [] }) {
    const [examenes, setExamenes] = useState(() => (Array.isArray(examenesIniciales) ? examenesIniciales : []).map(examen => ({
        ...examen,
        id: Number(examen.id),
        valor: Number(examen.valor) || 0,
        cantidad: Number(examen.cantidad) || 1,
    })));
    const [remisiones, setRemisiones] = useState([]);
    const [guardandoRemision, setGuardandoRemision] = useState(false);
    const totales = useMemo(() => calcularTotalesCotizacion(examenes, remisiones), [examenes, remisiones]);
    const filasImpresion = useMemo(
        () => construirFilasImpresionCotizacion(examenes, remisiones),
        [examenes, remisiones],
    );

    return (
        <>
            <div className="cotizacion-builder">
                <DatosExamenes
                    titulo="Exámenes y remisiones de la cotización"
                    formExamenes={examenes}
                    onUpdate={setExamenes}
                    remisiones={remisiones}
                    onRemisionesUpdate={setRemisiones}
                    persona={null}
                    mostrarResumen={false}
                    onChangeValores={() => {}}
                    onGuardandoRemisionChange={setGuardandoRemision}
                />

                <section aria-label="Resumen de la cotización" className="mt-4 rounded-lg bg-secondary p-4">
                    <div className="ml-auto flex max-w-sm flex-col gap-2">
                        <div className="flex items-center justify-between gap-8">
                            <span className="text-sm text-gray-500">Subtotal exámenes</span>
                            <span className="text-sm tabular-nums text-text">{formatearPesos(totales.subtotalExamenes)}</span>
                        </div>
                        {totales.subtotalRemisiones > 0 && (
                            <div className="flex items-center justify-between gap-8">
                                <span className="text-sm text-gray-500">Subtotal remisiones</span>
                                <span className="text-sm tabular-nums text-text">{formatearPesos(totales.subtotalRemisiones)}</span>
                            </div>
                        )}
                        <div className="border-t border-borders/60" />
                        <div className="flex items-center justify-between gap-8">
                            <span className="text-base font-semibold text-titles">Total</span>
                            <span className="text-2xl font-bold tabular-nums text-titles">{formatearPesos(totales.total)}</span>
                        </div>
                    </div>
                </section>

                {guardandoRemision && (
                    <p role="status" className="mt-2 text-sm text-gray-500">Guardando remisión...</p>
                )}
            </div>

            <section className="cotizacion-impresion" aria-label="Cotización imprimible">
                <table className="w-full text-sm">
                    <thead>
                        <tr>
                            <th className="py-2 text-left font-semibold">Examen</th>
                            <th className="py-2 text-right font-semibold">Cantidad</th>
                            <th className="py-2 text-right font-semibold">Valor unitario</th>
                            <th className="py-2 text-right font-semibold">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        {filasImpresion.map((fila, index) => (
                            <tr key={`${fila.nombre}-${index}`}>
                                <td className="py-2">{fila.nombre}</td>
                                <td className="py-2 text-right">{fila.cantidad}</td>
                                <td className="py-2 text-right">{formatearPesos(fila.valorUnitario)}</td>
                                <td className="py-2 text-right">{formatearPesos(fila.subtotal)}</td>
                            </tr>
                        ))}
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colSpan={3} className="py-3 text-right font-semibold">Total</td>
                            <td className="py-3 text-right text-lg font-bold">{formatearPesos(totales.total)}</td>
                        </tr>
                    </tfoot>
                </table>
            </section>
        </>
    );
}
