import React, { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';

function ReporteExamenIndividual({ config }) {
    const [filtros, setFiltros] = useState({
        fecha_inicio: config.fechaInicio,
        fecha_fin: config.fechaFin,
        sede_id: config.sedeId || '',
        sexo: config.sexo || '',
        edad: config.edad || '',
        edad_desde: config.edadDesde || '',
        edad_hasta: config.edadHasta || '',
    });
    const [pagina, setPagina] = useState(1);
    const [resultado, setResultado] = useState({ data: [], total: 0, last_page: 1 });
    const [cargando, setCargando] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        const rangoIncompleto = (filtros.edad_desde === '') !== (filtros.edad_hasta === '');
        const rangoInvertido = filtros.edad_desde !== '' && Number(filtros.edad_desde) > Number(filtros.edad_hasta);
        if (rangoIncompleto || rangoInvertido || filtros.fecha_inicio > filtros.fecha_fin) {
            setCargando(false);
            setError('');
            setResultado({ data: [], total: 0, last_page: 1 });
            return undefined;
        }

        const controller = new AbortController();
        const params = new URLSearchParams({
            ...Object.fromEntries(Object.entries(filtros).filter(([, value]) => value !== '')),
            page: String(pagina),
        });
        setCargando(true);
        setError('');
        fetch(`${config.dataUrl}?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then(async (response) => {
                const data = await response.json();
                if (!response.ok) throw new Error(data.message || 'No fue posible cargar el reporte.');
                return data;
            })
            .then(setResultado)
            .catch((requestError) => {
                if (requestError.name !== 'AbortError') setError(requestError.message || 'No fue posible cargar el reporte.');
            })
            .finally(() => {
                if (!controller.signal.aborted) setCargando(false);
            });

        return () => controller.abort();
    }, [config.dataUrl, filtros, pagina]);

    const actualizar = (campo) => (event) => {
        setFiltros((actuales) => ({ ...actuales, [campo]: event.target.value }));
        setPagina(1);
    };
    const campoClase = 'mt-1 block w-full rounded-lg border-borders bg-white text-text focus:border-primary focus:ring-primary';
    const rangoIncompleto = (filtros.edad_desde === '') !== (filtros.edad_hasta === '');
    const rangoInvertido = filtros.edad_desde !== '' && Number(filtros.edad_desde) > Number(filtros.edad_hasta);

    return (
        <div className="space-y-5">
            <section className="rounded-xl border border-borders bg-white p-5 shadow-sm">
                <h3 className="mb-4 text-lg font-semibold text-text">Filtros del reporte</h3>
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <label className="text-sm font-medium text-text">Desde
                        <input className={campoClase} type="date" value={filtros.fecha_inicio} onChange={actualizar('fecha_inicio')} />
                    </label>
                    <label className="text-sm font-medium text-text">Hasta
                        <input className={campoClase} type="date" value={filtros.fecha_fin} onChange={actualizar('fecha_fin')} />
                    </label>
                    {config.isAdmin && <label className="text-sm font-medium text-text">Sede
                        <select className={campoClase} value={filtros.sede_id} onChange={actualizar('sede_id')}>
                            <option value="">Todas las sedes</option>
                            {config.sedes.map((sede) => <option key={sede.id} value={sede.id}>{sede.nombre}</option>)}
                        </select>
                    </label>}
                    <label className="text-sm font-medium text-text">Sexo del paciente
                        <select className={campoClase} value={filtros.sexo} onChange={actualizar('sexo')}>
                            <option value="">Todos</option>
                            {config.sexos.map((sexo) => <option key={sexo.codigo} value={sexo.codigo}>{sexo.nombre}</option>)}
                        </select>
                    </label>
                    <label className="text-sm font-medium text-text">Edad exacta (años)
                        <input className={campoClase} type="number" min="0" max="120" placeholder="Todas" value={filtros.edad} onChange={actualizar('edad')} />
                    </label>
                    <label className="text-sm font-medium text-text">Edad desde
                        <input className={campoClase} type="number" min="0" max="120" placeholder="Años" value={filtros.edad_desde} onChange={actualizar('edad_desde')} />
                    </label>
                    <label className="text-sm font-medium text-text">Edad hasta
                        <input className={campoClase} type="number" min="0" max="120" placeholder="Años" value={filtros.edad_hasta} onChange={actualizar('edad_hasta')} />
                    </label>
                </div>
                {rangoIncompleto && <p className="mt-3 text-sm text-red-700" role="alert">Completa la edad desde y hasta para aplicar el rango.</p>}
                {rangoInvertido && <p className="mt-3 text-sm text-red-700" role="alert">La edad desde debe ser menor o igual a la edad hasta.</p>}
                {filtros.fecha_inicio > filtros.fecha_fin && <p className="mt-3 text-sm text-red-700" role="alert">La fecha inicial debe ser anterior a la fecha final.</p>}
                <p className="mt-3 text-sm text-titles">La edad corresponde a la edad actual del paciente.</p>
            </section>

            <section className="overflow-hidden rounded-xl border border-borders bg-white shadow-sm" aria-live="polite">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-borders px-5 py-4">
                    <h3 className="text-lg font-semibold text-text">Procedimientos del examen</h3>
                    <span className="text-sm text-titles">{cargando ? 'Actualizando…' : `${resultado.total} procedimientos`}</span>
                </div>
                {error ? <p className="p-5 text-red-700" role="alert">{error}</p> : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-slate-50 text-text">
                                <tr>
                                    <th className="px-4 py-3 font-semibold">Fecha</th>
                                    <th className="px-4 py-3 font-semibold">Orden</th>
                                    <th className="px-4 py-3 font-semibold">Paciente</th>
                                    <th className="px-4 py-3 font-semibold">Sexo</th>
                                    <th className="px-4 py-3 font-semibold">Sede</th>
                                    <th className="px-4 py-3 font-semibold">Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                {resultado.data.map((item) => (
                                    <tr key={item.id} className="border-t border-borders">
                                        <td className="whitespace-nowrap px-4 py-3">{item.fecha || 'Sin fecha'}</td>
                                        <td className="px-4 py-3">{item.orden || '—'}</td>
                                        <td className="px-4 py-3">{item.paciente}</td>
                                        <td className="px-4 py-3">{item.sexo}</td>
                                        <td className="px-4 py-3">{item.sede}</td>
                                        <td className="px-4 py-3">{item.estado}</td>
                                    </tr>
                                ))}
                                {!cargando && resultado.data.length === 0 && <tr><td colSpan="6" className="px-5 py-8 text-center text-titles">No hay procedimientos para estos filtros.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                )}
                <div className="flex items-center justify-between border-t border-borders px-5 py-3 text-sm">
                    <span className="text-titles">Página {resultado.current_page || pagina} de {resultado.last_page || 1}</span>
                    <div className="flex gap-2">
                        <button type="button" disabled={pagina <= 1 || cargando} onClick={() => setPagina((actual) => actual - 1)} className="rounded-lg border border-borders px-3 py-1.5 text-text disabled:opacity-50">Anterior</button>
                        <button type="button" disabled={pagina >= (resultado.last_page || 1) || cargando} onClick={() => setPagina((actual) => actual + 1)} className="rounded-lg border border-borders px-3 py-1.5 text-text disabled:opacity-50">Siguiente</button>
                    </div>
                </div>
            </section>
        </div>
    );
}

const elemento = document.getElementById('reporte-examen-individual-react');
if (elemento) {
    const config = JSON.parse(elemento.dataset.config);
    createRoot(elemento).render(<ReporteExamenIndividual config={config} />);
}
