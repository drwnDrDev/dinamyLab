// hooks/useOrderValidation.js
import { useState } from 'react';

// Reglas de validación COMPLETAS para tu laboratorio
const validationRules = {
  numero_orden: {
    required: true,
    validate: (value) => typeof value === 'string' && value.trim().length > 0 && value.length <= 255,
    message: "El número de orden es obligatorio y no puede superar 255 caracteres"
  },
  
  paciente_id: {
    required: true,
    validate: (value) => value !== null && value > 0,
    message: "Debe seleccionar un paciente válido"
  },
  
  examenes: {
    required: true,
    validate: (_, formData) => Boolean(formData.examenes?.length || formData.remisiones?.length),
    message: "Debe agregar al menos un examen o una remisión"
  },
  
  cod_servicio: {
    required: true,
    validate: (value, formData) => !formData.examenes?.length || Boolean(value),
    message: "Debe seleccionar un servicio válido"
  },

  via_ingreso: {
    required: true,
    validate: (value, formData) => !formData.examenes?.length || Boolean(value),
    message: "Debe seleccionar una vía de ingreso válida"
  },
  
  cie_principal: {
    required: true,
    validate: (value, formData) => !formData.examenes?.length || Boolean(value),
    message: "El diagnóstico principal es obligatorio",
  },

  finalidad: {
    required: true,
    validate: (value, formData) => !formData.examenes?.length || Boolean(value),
    message: "Debe seleccionar una finalidad válida"
  },

  modalidad: {
    required: true,
    validate: (value, formData) => !formData.examenes?.length || Boolean(value),
    message: "Debe seleccionar una modalidad válida"
  },

  descuento: {
    required: false,
    validate: (value) => value === undefined || (Number.isFinite(Number(value)) && Number(value) >= 0),
    message: "El descuento no puede ser negativo"
  },

  abono: {
    required: true,
    validate: (value, formData) =>
      value !== '' && value !== null && value !== undefined
      && Number.isFinite(Number(value))
      && Number(value) >= 0
      && Number(value) <= (formData.total || 0),
    message: "El abono es obligatorio y no puede exceder el total"
  },
  
  total: {
    required: true,
    validate: (value) => value >= 0,
    message: "El total no puede ser negativo"
  }
};

export function useOrderValidation() {
  const [errors, setErrors] = useState({});

  const validateField = (fieldName, value, formData = {}) => {
    const rule = validationRules[fieldName];
    if (!rule) return true;
    if (rule.required) {
      if (rule.validate) {
        return rule.validate(value, formData);
      }
      return value !== null && value !== '' && value !== undefined;
    }
    if (!rule.required && rule.validate) {
      return rule.validate(value, formData);
    }
    return true;
  };

  const validateForm = (formData) => {
    const newErrors = {};
    let isValid = true;

    Object.keys(validationRules).forEach(fieldName => {
      const value = formData[fieldName];
      const rule = validationRules[fieldName];
      
      if (!validateField(fieldName, value, formData)) {
        newErrors[fieldName] = rule.message;
        isValid = false;
      }
    });

    setErrors(newErrors);
    return isValid;
  };

  const clearError = (fieldName) => {
    setErrors(prev => ({ ...prev, [fieldName]: '' }));
  };

  return { errors, validateForm, validateField, clearError };
}
