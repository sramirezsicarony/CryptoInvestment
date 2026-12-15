<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreWatchlistItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cmc_id' => ['required', 'integer', 'min:1', 'exists:cryptocurrencies,cmc_id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cmc_id.required' => 'Selecciona una moneda.',
            'cmc_id.integer' => 'La moneda seleccionada no es válida.',
            'cmc_id.min' => 'La moneda seleccionada no es válida.',
            'cmc_id.exists' => 'La moneda no existe en el catálogo.',
        ];
    }
}
