<?php

namespace App\Http\Requests;

use App\Models\Persona;
use App\Models\TipoDocumento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePersonaFieldRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $field = (string) ($this->route('campo') ?? 'telefono');

        if (! $user) {
            return false;
        }

        if (in_array($field, ['tipo_documento_id', 'numero_documento'], true)) {
            return $user->hasRole('admin');
        }

        return $user->hasRole('admin') || $user->can('editar_persona');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('sexo'))) {
            $this->merge(['sexo' => strtoupper(trim($this->input('sexo')))]);
        }
    }

    public function rules(): array
    {
        $field = (string) ($this->route('campo') ?? 'telefono');

        return match ($field) {
            'primer_nombre', 'primer_apellido' => [$field => ['required', 'string', 'max:255']],
            'segundo_nombre', 'segundo_apellido' => [$field => ['nullable', 'string', 'max:255']],
            'fecha_nacimiento' => [$field => ['nullable', 'date', 'before_or_equal:today']],
            'sexo' => [$field => ['nullable', 'exists:sexos,codigo']],
            'tipo_documento_id' => [$field => [
                'required',
                'integer',
                Rule::exists('tipo_documentos', 'id')->where(fn ($query) => $query->where('es_paciente', true)),
            ]],
            'numero_documento' => $this->numeroDocumentoRules(),
            'telefono' => [$field => ['nullable', 'string', 'size:10']],
            'municipio_id' => [$field => ['nullable', 'integer', 'exists:municipios,id']],
            'direccion' => [$field => ['nullable', 'string', 'max:255']],
            'eps' => [$field => ['required', 'string', 'max:255']],
            'tipo_afiliacion' => [$field => ['required', 'string', 'exists:tipos_afiliaciones,codigo']],
            default => [],
        };
    }

    /**
     * @return array<int, mixed>
     */
    private function numeroDocumentoRules(): array
    {
        /** @var Persona $persona */
        $persona = $this->route('persona');
        $codigoTipoDocumento = $persona->tipo_documento?->cod_rips;
        $rules = [
            'required',
            'string',
            'min:3',
            'max:16',
            Rule::unique('personas', 'numero_documento')->ignore($persona->id),
        ];

        if ($codigoTipoDocumento) {
            $rules[] = TipoDocumento::regexPorCodigoRips($codigoTipoDocumento);
        }

        return ['numero_documento' => $rules];
    }
}
