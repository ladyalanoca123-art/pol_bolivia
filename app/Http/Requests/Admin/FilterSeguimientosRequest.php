<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Filtros de la lista de seguimientos: búsqueda por mascota o familia, estado y voluntario. */
class FilterSeguimientosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'buscar' => ['nullable', 'string', 'max:100'],
            // «listos»: activos con las 2 visitas y nada pendiente (SeguimientoAdopcion::scopeListosParaCerrar).
            'estado' => ['nullable', Rule::in(['sin_asignar', 'activo', 'listos', 'cerrado'])],
            'voluntario' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
