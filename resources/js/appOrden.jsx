import React from 'react';
import { createRoot } from 'react-dom/client';
import CrearOrdenComponent from './components/CrearOrdenComponent'
import AgregarItemsOrden from './components/AgregarItemsOrden';



if (document.getElementById('react-crear-orden')) {
    const element = document.getElementById('react-crear-orden');
    const persona = JSON.parse(element.getAttribute('data-persona')) ?? null;
    const root = createRoot(element);
    root.render(<CrearOrdenComponent paciente={persona} />);
}

if (document.getElementById('react-agregar-items-orden')) {
    const element = document.getElementById('react-agregar-items-orden');
    const datos = JSON.parse(element.getAttribute('data-datos'));
    createRoot(element).render(<AgregarItemsOrden datos={datos} formId="editar-orden" />);
}
