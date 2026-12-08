<?php

namespace App\Http\Requests\Seguimientos;

use App\Models\SeguimientoAdopcion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Cierre de un seguimiento: cómo terminó (adopción completa o devolución) y una observación opcional. */
class CloseSeguimientoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Lo autoriza el controlador (Gate «close»).
    }

    public function rules(): array
    {
        return [
            'resultado_cierre' => ['required', Rule::in(array_keys(SeguimientoAdopcion::RESULTADOS_CIERRE))],
            'observaciones_cierre' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'resultado_cierre.required' => 'Indica cómo terminó la adopción: adopción completa o devolución.',
            'resultado_cierre.in' => 'Elige «Adopción completa» o «Devolución».',
            'observaciones_cierre.max' => 'La observación no puede superar los 1000 caracteres.',
        ];
    }
}
