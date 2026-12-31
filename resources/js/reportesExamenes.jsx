import React, { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';

function ReporteExamenes({ config }) {
    const [filtros, setFiltros] = useState({
        fecha_inicio: config.fechaInicio,
        fecha_fin: config.fechaFin,
        sede_id: config.sedeId || '',
        sexo: '',
        edad: '',
        edad_desde: '',
        edad_hasta: '',
    });
    const [resultados, setResultados] = useState([]);
    const [cargando, setCargando] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        const rangoIncompleto = (filtros.edad_desde === '') !== (filtros.edad_hasta === '');
        const rangoInvertido = filtros.edad_desde !== '' && Number(filtros.edad_desde) > Number(filtros.edad_hasta);
        if (rangoIncompleto || rangoInvertido || filtros.fecha_inicio > filtros.fecha_fin) {
            setCargando(false);
            setError('');
            return undefined;
        }
        const controller = new AbortController();
        const params = new URLSearchParams(
            Object.entries(filtros).filter(([, value]) => value !== '')
        );

        setCargando(true);
        setError('');
        fetch(`${config.dataUrl}?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then(async (response) => {
                const data = await response.json();
                if (!response.ok) {
                    throw new Error(data.message || 'No fue posible cargar el reporte.');
                }
                return data;
            })
            .then(setResultados)
            .catch((requestError) => {
                if (requestError.name !== 'AbortError') {
                    setError(requestError.message || 'No fue posible cargar el reporte.');
                }
            })
            .finally(() => {
                if (!controller.signal.aborted) setCargando(false);
            });

        return () => controller.abort();
    }, [filtros, config.dataUrl]);

    const actualizar = (campo) => (event) => {
        setFiltros((actuales) => ({ ...actuales, [campo]: event.target.value }));
    };
    const total = resultados.reduce((suma, item) => suma + item.total, 0);
    const campoClase = 'mt-1 block w-full rounded-lg border-borders bg-white text-text focus:border-primary focus:ring-primary';
    const filtrosUrl = new URLSearchParams(Object.entries(filtros).filter(([, value]) => value !== '')).toString();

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
                    {config.isAdmin && (
                        <label className="text-sm font-medium text-text">Sede
                            <select className={campoClase} value={filtros.sede_id} onChange={actualizar('sede_id')}>
                                <option value="">Todas las sedes</option>
                                {config.sedes.map((sede) => <option key={sede.id} value={sede.id}>{sede.nombre}</option>)}
                            </select>
                        </label>
                    )}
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
                {filtros.edad_desde !== '' && filtros.edad_hasta !== '' && Number(filtros.edad_desde) > Number(filtros.edad_hasta) && (
                    <p className="mt-3 text-sm text-red-700" role="alert">La edad desde debe ser menor o igual a la edad hasta.</p>
                )}
                <p className="mt-3 text-sm text-titles">La edad corresponde a la edad actual del paciente.</p>
            </section>

            <section className="overflow-hidden rounded-xl border border-borders bg-white shadow-sm" aria-live="polite">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-borders px-5 py-4">
                    <h3 className="text-lg font-semibold text-text">Procedimientos por examen</h3>
                    <span className="text-sm text-titles">{cargando ? 'Actualizando…' : `${total} procedimientos · ${resultados.length} exámenes`}</span>
                </div>
                {error ? <p className="p-5 text-red-700" role="alert">{error}</p> : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-slate-50 text-text">
                                <tr><th className="px-5 py-3 font-semibold">Examen</th><th className="px-5 py-3 text-right font-semibold">Procedimientos</th></tr>
                            </thead>
                            <tbody>
                                {resultados.map((item) => (
                                    <tr key={item.examen} className="border-t border-borders">
                                        <td className="px-5 py-3 text-text">
                                            <a className="font-semibold text-cyan-700 underline" href={`${config.showUrl.replace('__EXAMEN__', item.id)}${filtrosUrl ? `?${filtrosUrl}` : ''}`}>
                                                {item.examen}
                                            </a>
                                        </td>
                                        <td className="px-5 py-3 text-right tabular-nums text-text">{item.total}</td>
                                    </tr>
                                ))}
                                {!cargando && resultados.length === 0 && <tr><td colSpan="2" className="px-5 py-8 text-center text-titles">No hay procedimientos para estos filtros.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
        </div>
    );
}

const elemento = document.getElementById('reporte-examenes-react');
if (elemento) {
    const config = JSON.parse(elemento.dataset.config);
    createRoot(elemento).render(<ReporteExamenes config={config} />);
}
