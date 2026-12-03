import React, { useEffect, useState } from 'react';
import DatosExamenes from './DatosExamenes';
import { toast } from '../lib/toast';

export default function AgregarItemsOrden({ datos, formId }) {
    const [examenes, setExamenes] = useState(() => datos.examenes_nuevos.map(item => ({
        ...datos.catalogo_examenes.find(examen => examen.id === Number(item.id)),
        id: Number(item.id),
        cantidad: item.cantidad,
    })));
    const [remisiones, setRemisiones] = useState(datos.nuevas_remisiones);
    const [guardandoRemision, setGuardandoRemision] = useState(false);

    useEffect(() => {
        const form = document.getElementById(formId);
        const guardar = document.querySelector(`button[form="${formId}"][type="submit"]`);
        guardar.disabled = guardandoRemision;
        const bloquearEnvio = event => {
            if (!guardandoRemision) return;
            event.preventDefault();
            toast.warning('Espera a que termine de guardarse la remisión.');
        };
        form.addEventListener('submit', bloquearEnvio);
        return () => {
            guardar.disabled = false;
            form.removeEventListener('submit', bloquearEnvio);
        };
    }, [formId, guardandoRemision]);

    return (
        <>
            <DatosExamenes
                titulo="Agregar exámenes y remisiones"
                formExamenes={examenes}
                onUpdate={setExamenes}
                remisiones={remisiones}
                onRemisionesUpdate={setRemisiones}
                persona={datos.persona}
                examenesExistentes={datos.examenes_existentes}
                remisionesExistentes={datos.remisiones_existentes}
                mostrarResumen={false}
                onGuardandoRemisionChange={setGuardandoRemision}
            />
            {examenes.map((examen, index) => (
                <React.Fragment key={examen.id}>
                    <input type="hidden" form={formId} name={`examenes_nuevos[${index}][id]`} value={examen.id} />
                    <input type="hidden" form={formId} name={`examenes_nuevos[${index}][cantidad]`} value={examen.cantidad} />
                </React.Fragment>
            ))}
            {remisiones.map((remision, index) => (
                ['valor_remision_id', 'ips_externa_id', 'cup', 'nombre', 'valor', 'destino'].map(campo => (
                    <input key={`${index}-${campo}`} type="hidden" form={formId}
                        name={`nuevas_remisiones[${index}][${campo}]`} value={remision[campo] ?? ''} />
                ))
            ))}
        </>
    );
}
