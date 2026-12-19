import React, { useState, useEffect } from 'react';
import FormPersona from './FormPersona';
import DatosExamenes from './DatosExamenes';
import CompletedCheck from './CompletedCheck';
import DatosPersona from './DatosPersona';
import DatosOrden from './DatosOrden';
import StepperOrden from './StepperOrden';
import useAxiosAuth from './hooks/useAxiosAuth';
import ordenDataDefault from './ordenDataDefault';
import { useOrderValidation } from './hooks/useOrdenValidation';
import { toast } from '../lib/toast';

const TOAST_ORDEN = 'crear-orden';

const formatCOP = (value) =>
    new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', maximumFractionDigits: 0 }).format(value);

const CrearOrdenComponent = ({ paciente, dataDefoult = ordenDataDefault }) => {
    const { axiosInstance, csrfLoaded } = useAxiosAuth();
    const [next_numero, setNextNumero] = useState(null);
    const [numeroOrdenDuplicado, setNumeroOrdenDuplicado] = useState(false);
    const [sugerenciaNumeroOrden, setSugerenciaNumeroOrden] = useState('');
    const [errorVerificacionNumero, setErrorVerificacionNumero] = useState('');

    useEffect(() => {
        const fetchNextNumero = async () => {
            try {
                const response = await axiosInstance.get('/api/ordenes/max-numero');
                if (response.status === 200) {
                    setNextNumero(response.data.next_numero);
                }
            } catch (error) {
                console.error('Error al obtener el siguiente número de orden:', error);
            }
        };
        fetchNextNumero();
    }, [axiosInstance]);

    const initialFormState = {
        numero_orden: next_numero || '',
        paciente_id: null,
        examenes: [],
        remisiones: [],
        pendiente_muestra: false,
        cod_servicio: null,
        via_ingreso: '',
        cie_principal: null,
        cie_relacionado: null,
        finalidad: '',
        modalidad: '',
        abono: 0,
        descuento: 0,
        total: 0,
        fecha_orden: new Date().toISOString().split('T')[0] + ' ' + new Date().toTimeString().slice(0, 5),
    };

    const [persona, setPersona] = useState(paciente || null);
    const [loading, setLoading] = useState(false);
    const [guardandoRemision, setGuardandoRemision] = useState(false);
    const [completeMessage, setCompleteMessage] = useState(false);
    const [formOrden, setFormOrden] = useState(initialFormState);
    const [currentStep, setCurrentStep] = useState(1);
    const [stepError, setStepError] = useState(null);
    const { validateForm, validateField, errors, clearError } = useOrderValidation();

    useEffect(() => {
        const numero = formOrden.numero_orden.trim();
        if (!csrfLoaded || numero.length === 0 || numero.length > 255) {
            setNumeroOrdenDuplicado(false);
            setErrorVerificacionNumero('');
            return undefined;
        }

        let cancelled = false;
        const timer = setTimeout(async () => {
            try {
                const response = await axiosInstance.get('/api/ordenes/verificar-numero', {
                    params: { numero_orden: numero },
                });
                if (cancelled) return;
                setNumeroOrdenDuplicado(response.data.usado);
                setSugerenciaNumeroOrden(response.data.sugerencia || '');
                setErrorVerificacionNumero('');
            } catch (verificationError) {
                if (cancelled) return;
                setErrorVerificacionNumero(
                    verificationError.response?.data?.message || 'No se pudo verificar si el número ya está en uso.'
                );
                console.error('Error al verificar el número de orden:', verificationError);
            }
        }, 350);

        return () => {
            cancelled = true;
            clearTimeout(timer);
        };
    }, [axiosInstance, csrfLoaded, formOrden.numero_orden]);

    useEffect(() => {
        if (!persona) return;
        setFormOrden(prev => ({ ...prev, paciente_id: persona.id || null }));
    }, [persona]);

    useEffect(() => {
        if (next_numero !== null) {
            setFormOrden(prev => ({ ...prev, numero_orden: next_numero }));
        }
    }, [next_numero]);

    useEffect(() => {
        if (dataDefoult && Object.keys(dataDefoult).length > 0) {
            const { cod_servicio, via_ingreso, cie_principal, cie_relacionado, finalidad, modalidad } = dataDefoult;
            setFormOrden(prev => ({
                ...prev,
                cod_servicio: cod_servicio || prev.cod_servicio,
                via_ingreso: via_ingreso || prev.via_ingreso,
                cie_principal: cie_principal || prev.cie_principal,
                cie_relacionado: cie_relacionado || prev.cie_relacionado,
                finalidad: finalidad || prev.finalidad,
                modalidad: modalidad || prev.modalidad,
            }));
        }
    }, []);

    const handlePersonaUpdate = (nuevaPersona) => {
        if (!nuevaPersona) return;
        const datosPersona = nuevaPersona?.data || nuevaPersona;
        if (!datosPersona.id) return;
        setPersona(datosPersona);
        setStepError(null);
    };

    const handleTablasRefUpdate = (e) => {
        const { name, value, type, checked } = e.target;
        setFormOrden(prev => ({ ...prev, [name]: type === 'checkbox' ? checked : value }));
        if (name === 'numero_orden') {
            setNumeroOrdenDuplicado(false);
            setErrorVerificacionNumero('');
        }
        clearError(name);
    };

    const handleValoresUpdate = (name, value) => {
        setFormOrden(prev => ({ ...prev, [name]: value }));
        clearError(name);
    };

    const getStepError = (step) => {
        switch (step) {
            case 1:
                return !persona ? 'Debe seleccionar o registrar un paciente para continuar.' : null;
            case 2:
                return formOrden.examenes.length === 0 && formOrden.remisiones.length === 0
                    ? 'Debe agregar al menos un examen o una remisión para continuar.'
                    : null;
            case 3: {
                if (formOrden.examenes.length === 0) return null;
                const campos = [
                    ['modalidad', 'Modalidad de atención'],
                    ['cod_servicio', 'Servicio habilitado'],
                    ['cie_principal', 'CIE principal'],
                    ['finalidad', 'Finalidad de consulta'],
                    ['via_ingreso', 'Vía de ingreso'],
                ];
                const faltantes = campos
                    .filter(([campo]) => !formOrden[campo])
                    .map(([, etiqueta]) => etiqueta);
                return faltantes.length > 0
                    ? `Complete estos campos para continuar: ${faltantes.join(', ')}.`
                    : null;
            }
            default:
                return null;
        }
    };

    const handleNext = () => {
        toast.dismiss(TOAST_ORDEN);
        const err = getStepError(currentStep);
        if (err) {
            setStepError(err);
            return;
        }
        setStepError(null);
        setCurrentStep(prev => Math.min(prev + 1, 4));
    };

    const handlePrev = () => {
        setStepError(null);
        toast.dismiss(TOAST_ORDEN);
        setCurrentStep(prev => Math.max(prev - 1, 1));
    };

    const handleSubmit = async (e) => {
        e.preventDefault();

        if (!csrfLoaded) {
            toast.warning('Autenticación en progreso, intente de nuevo.', { key: TOAST_ORDEN });
            return;
        }

        if (!validateForm(formOrden)) {
            const campos = [
                ['numero_orden', 'Número de orden', 3],
                ['paciente_id', 'Paciente', 1],
                ['examenes', 'Exámenes', 2],
                ['modalidad', 'Modalidad de atención', 3],
                ['cod_servicio', 'Servicio habilitado', 3],
                ['cie_principal', 'CIE principal', 3],
                ['finalidad', 'Finalidad de consulta', 3],
                ['via_ingreso', 'Vía de ingreso', 3],
                ['abono', 'Abono', 2],
                ['descuento', 'Descuento', 2],
                ['total', 'Total', 2],
            ];
            const primerCampoInvalido = campos.find(([campo]) => !validateField(campo, formOrden[campo], formOrden));
            const paso = primerCampoInvalido?.[2] ?? 3;
            const camposInvalidos = campos
                .filter(([campo]) => !validateField(campo, formOrden[campo], formOrden))
                .map(([, etiqueta]) => etiqueta);

            setStepError(`Revise estos datos antes de crear la orden: ${camposInvalidos.join(', ')}.`);
            setCurrentStep(paso);
            return;
        }

        if (numeroOrdenDuplicado) {
            setCurrentStep(3);
            toast.error('Ese número de orden ya fue usado en esta sede. Ingrese otro número antes de continuar.', { key: TOAST_ORDEN });
            return;
        }

        setLoading(true);
        toast.dismiss(TOAST_ORDEN);

        try {
            const response = await axiosInstance.post('/api/ordenes', formOrden);
            setCompleteMessage(true);
            if (response?.data?.data?.id) {
                window.location.href = `/ordenes-medicas/${response.data.data.id}/ver`;
            }
        } catch (err) {
            const validationErrors = err.response?.data?.errors;
            const validationMessages = validationErrors && typeof validationErrors === 'object'
                ? Object.values(validationErrors).flat().filter(message => typeof message === 'string')
                : [];

            if (validationMessages.length > 0) {
                const invalidFields = Object.keys(validationErrors);
                const paso = invalidFields.some(campo => campo === 'paciente_id')
                    ? 1
                    : invalidFields.some(campo =>
                        campo.startsWith('examenes')
                        || campo.startsWith('remisiones')
                        || ['abono', 'descuento', 'total'].includes(campo)
                    )
                        ? 2
                        : invalidFields.some(campo => ['modalidad', 'cod_servicio', 'cie_principal', 'cie_relacionado', 'finalidad', 'via_ingreso', 'numero_orden'].includes(campo))
                            ? 3
                            : 4;

                setCurrentStep(paso);
                toast.error(validationMessages.join(' '), { title: 'No se pudo crear la orden', key: TOAST_ORDEN });
            } else {
                toast.error(err.response?.data?.message || 'Error al crear la orden. Intente nuevamente.', { key: TOAST_ORDEN });
            }
        } finally {
            setLoading(false);
        }
    };

    const stepTitles = {
        1: 'Paciente',
        2: 'Exámenes',
        3: 'Datos de la Orden',
        4: 'Resumen y Confirmación',
    };

    return (
        <>
            {completeMessage && <CompletedCheck />}

            <div
                className="crear-orden-wrapper max-w-3xl mx-auto px-4 py-6"
                onKeyDown={(e) => e.key === 'Enter' && e.preventDefault()}
            >

                {/* Barra de progreso */}
                <StepperOrden currentStep={currentStep} />

                {/* Tarjeta principal */}
                <div className="bg-background rounded-xl border border-secondary shadow-sm overflow-hidden">

                    {/* Header de la tarjeta */}
                    <div className="px-6 py-4 border-b border-secondary bg-white flex items-center justify-between">
                        <div>
                            <p className="text-xs text-gray-400 uppercase tracking-wide font-medium">
                                Paso {currentStep} de 4
                            </p>
                            <h1 className="text-xl font-bold text-titles mt-0.5">
                                {stepTitles[currentStep]}
                            </h1>
                        </div>
                        {/* Número de orden */}
                        <div className="flex flex-wrap items-center gap-2">
                            <label htmlFor="numero_orden" className="text-sm text-gray-500 font-medium">
                                Orden N°
                            </label>
                            <input
                                type="text"
                                id="numero_orden"
                                maxLength={255}
                                title="Máximo 255 caracteres"
                                autoComplete="off"
                                onChange={handleTablasRefUpdate}
                                name="numero_orden"
                                value={formOrden.numero_orden}
                                className={`h-9 w-48 px-2 text-lg text-center font-semibold text-primary bg-white rounded-md border-0 focus:outline-none transition-colors ${
                                    errors.numero_orden
                                        ? 'ring-1 ring-red-400 focus:ring-2 focus:ring-red-500'
                                        : 'ring-1 ring-borders focus:ring-2 focus:ring-primary'
                                }`}
                            />
                            {numeroOrdenDuplicado && (
                                <p className="basis-full text-sm text-red-600" role="alert">
                                    Este número ya fue usado. Sugerencia: {sugerenciaNumeroOrden || 'ingrese otro número'}.
                                </p>
                            )}
                            {errorVerificacionNumero && (
                                <p className="basis-full text-sm text-amber-700" role="status">{errorVerificacionNumero}</p>
                            )}
                        </div>
                    </div>

                    {/* Contenido del paso */}
                    <div className="px-6 py-5">

                        {/* Banner de error de paso (validación) */}
                        {stepError && (
                            <div
                                className="mb-4 p-3 bg-amber-50 border border-amber-200 text-amber-800 rounded-md text-sm flex items-start gap-2"
                                role="alert"
                                aria-live="assertive"
                            >
                                <svg className="w-4 h-4 mt-0.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                                </svg>
                                {stepError}
                            </div>
                        )}

                        {/* PASO 1: Paciente */}
                        {currentStep === 1 && (
                            persona ? (
                                <>
                                    <DatosPersona persona={persona} />
                                    <div className="mt-4 flex justify-end">
                                        <button
                                            type="button"
                                            onClick={() => setPersona(null)}
                                            className="text-sm text-gray-500 hover:text-titles underline"
                                        >
                                            Cambiar paciente
                                        </button>
                                    </div>
                                </>
                            ) : (
                                <FormPersona
                                    persona={null}
                                    setPersona={handlePersonaUpdate}
                                    perfil="Paciente"
                                    showTitle={false}
                                />
                            )
                        )}

                        {/* PASO 2: Exámenes (se mantiene montado para conservar abono y descuento) */}
                        <div className={currentStep === 2 ? '' : 'hidden'}>
                            <DatosExamenes
                                formExamenes={formOrden.examenes}
                                remisiones={formOrden.remisiones}
                                onUpdate={(nuevosExamenes) =>
                                    setFormOrden(prev => ({ ...prev, examenes: nuevosExamenes }))
                                }
                                onRemisionesUpdate={(nuevasRemisiones) =>
                                    setFormOrden(prev => ({ ...prev, remisiones: nuevasRemisiones }))
                                }
                                persona={persona}
                                onChangeValores={handleValoresUpdate}
                                abono={formOrden.abono}
                                descuento={formOrden.descuento}
                                onGuardandoRemisionChange={setGuardandoRemision}
                            />
                        </div>

                        {/* PASO 3: Datos de la Orden */}
                        {currentStep === 3 && (
                            <DatosOrden
                                formOrden={formOrden}
                                onUpdate={handleTablasRefUpdate}
                                error={errors}
                            />
                        )}

                        {/* PASO 4: Resumen */}
                        {currentStep === 4 && (
                            <div className="space-y-4">
                                <div className="p-4 bg-white border border-secondary rounded-lg">
                                    <h3 className="text-sm font-semibold text-titles mb-2">Paciente</h3>
                                    <DatosPersona persona={persona} />
                                </div>
                                <div className="p-4 bg-white border border-secondary rounded-lg">
                                    <h3 className="text-sm font-semibold text-titles mb-2">
                                        Exámenes ({formOrden.examenes.length}) y remisiones ({formOrden.remisiones.length})
                                    </h3>
                                    <p className="mb-2 text-sm text-text">Estado inicial: {formOrden.pendiente_muestra ? 'Pendiente por muestra' : 'En proceso'}</p>
                                    <ul className="text-sm text-text space-y-1">
                                        {formOrden.examenes.map((ex, i) => (
                                            <li key={i} className="flex justify-between">
                                                <span>{ex.nombre}</span>
                                                <span className="text-gray-500">×{ex.cantidad || 1}</span>
                                            </li>
                                        ))}
                                    </ul>
                                    {formOrden.remisiones.length > 0 && (
                                        <>
                                            <h4 className="text-sm font-semibold text-titles mt-4 mb-2">Remisiones</h4>
                                            <ul className="text-sm text-text space-y-1">
                                                {formOrden.remisiones.map((remision, index) => (
                                                        <li key={`${remision.cup}-${index}`} className="flex justify-between gap-4">
                                                            <span>
                                                                {remision.nombre} · CUP {remision.cup}
                                                                <span className="block text-xs text-gray-500">
                                                                    Destino: {remision.destino}
                                                                </span>
                                                            </span>
                                                            <span>{formatCOP(remision.valor)}</span>
                                                        </li>
                                                ))}
                                            </ul>
                                        </>
                                    )}
                                </div>
                                <div className="p-4 bg-white border border-secondary rounded-lg">
                                    <h3 className="text-sm font-semibold text-titles mb-2">Total a cobrar</h3>
                                    <p className="text-2xl font-bold text-titles">
                                        {formatCOP(formOrden.total)}
                                    </p>
                                    {formOrden.descuento > 0 && (
                                        <p className="text-sm text-titles mt-2">Descuento aplicado: {formatCOP(formOrden.descuento)}</p>
                                    )}
                                    {formOrden.abono > 0 && (
                                        <p className="text-sm text-gray-500 mt-1">
                                            Abono: {formatCOP(formOrden.abono)}
                                        </p>
                                    )}
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Footer de navegación */}
                    <div className="px-6 py-4 border-t border-secondary bg-white flex items-center justify-between">
                        <button
                            type="button"
                            onClick={handlePrev}
                            disabled={currentStep === 1 || guardandoRemision}
                            className="inline-flex items-center gap-2 px-4 py-2 border border-borders text-titles bg-white rounded-md text-sm font-medium hover:bg-secondary transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
                        >
                            <svg className="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                <path strokeLinecap="round" strokeLinejoin="round" d="M15 19l-7-7 7-7" />
                            </svg>
                            Anterior
                        </button>

                        {currentStep < 4 ? (
                            <button
                                type="button"
                                onClick={handleNext}
                                disabled={guardandoRemision}
                                className="inline-flex items-center gap-2 px-4 py-2 bg-primary text-white rounded-md text-sm font-medium hover:bg-titles transition-colors disabled:opacity-50"
                            >
                                Siguiente
                                <svg className="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2} aria-hidden="true">
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M9 5l7 7-7 7" />
                                </svg>
                            </button>
                        ) : (
                            <button
                                type="button"
                                onClick={handleSubmit}
                                disabled={loading}
                                className="inline-flex items-center gap-2 px-5 py-2 bg-primary text-white rounded-md text-sm font-semibold hover:bg-titles transition-colors disabled:opacity-50"
                            >
                                {loading ? (
                                    <>
                                        <span
                                            aria-hidden="true"
                                            className="h-4 w-4 rounded-full border-b-2 border-white animate-spin"
                                        />
                                        <span>Creando orden...</span>
                                    </>
                                ) : (
                                    <>
                                        <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2} aria-hidden="true">
                                            <path strokeLinecap="round" strokeLinejoin="round" d="M5 13l4 4L19 7" />
                                        </svg>
                                        <span>Crear Orden</span>
                                    </>
                                )}
                            </button>
                        )}
                    </div>

                </div>
            </div>
        </>
    );
};

export default CrearOrdenComponent;
