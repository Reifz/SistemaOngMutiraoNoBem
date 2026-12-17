<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TurmaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['idade_minima', 'idade_maxima', 'capacidade'] as $field) {
            $value = $this->input($field);
            if (is_string($value) && preg_match('/^[0-9]+$/D', $value)) {
                $this->merge([$field => ltrim($value, '0') ?: '0']);
            }
        }
    }

    public function rules(): array
    {
        return [
            'nome' => 'required|string|max:255',
            'turno' => 'required|string',
            'capacidade' => 'required|integer|min:1',
            'idade_minima' => 'nullable|integer|min:0',
            'idade_maxima' => 'nullable|integer|min:0',
            'ativa' => 'boolean',
        ];
    }
}
