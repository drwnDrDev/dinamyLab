<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrdenStoreRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'numero_orden' => [
                'required',
                'string',
                'max:255',
                Rule::unique('ordenes_medicas', 'numero')
                    ->where('sede_id', session('sede')->id ?? 1),
            ],
            'pendiente_muestra' => ['sometimes', 'boolean'],
            'paciente_id' => 'required|exists:personas,id',
            'examenes' => 'required|array',
            'examenes.*.id' => 'required|exists:examenes,id',
            'examenes.*.cantidad' => 'required|integer|min:1',
            'acompaniante_id' => 'nullable|exists:personas,id',
            'observaciones' => 'nullable|string|max:1000',
            'descuento' => 'nullable|numeric|min:0|decimal:0,2|max:99999999.99',
            'abono' => 'nullable|numeric|min:0|decimal:0,2|max:99999999.99',

        ];
    }
}
