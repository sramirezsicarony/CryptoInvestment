<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Rango del historial: rápido (range=24h|7d|30d) o personalizado (from/to en fecha local).
 */
class CoinHistoryRequest extends FormRequest
{
    public const QUICK_RANGES = ['24h' => 1, '7d' => 7, '30d' => 30];

    public const MAX_DAYS = 366;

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
            'range' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::QUICK_RANGES)), 'prohibits:from,to'],
            'from' => ['required_without:range', 'date_format:Y-m-d'],
            'to' => ['required_without:range', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'range.in' => 'El rango debe ser 24h, 7d o 30d.',
            'range.prohibits' => 'Usa un rango rápido o fechas desde/hasta, no ambos.',
            'from.required_without' => 'Indica la fecha "desde" o elige un rango rápido.',
            'to.required_without' => 'Indica la fecha "hasta" o elige un rango rápido.',
            'from.date_format' => 'La fecha "desde" debe tener el formato AAAA-MM-DD.',
            'to.date_format' => 'La fecha "hasta" debe tener el formato AAAA-MM-DD.',
            'to.after_or_equal' => 'La fecha "hasta" no puede ser anterior a "desde".',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->filled('range')) {
                    return;
                }

                [$from, $to] = $this->period();

                if ($from->diffInDays($to) > self::MAX_DAYS) {
                    $validator->errors()->add('to', 'El rango máximo es de un año.');
                }
            },
        ];
    }

    /**
     * Periodo solicitado en UTC. Las fechas from/to se interpretan en la zona horaria
     * de visualización y abarcan los días completos.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function period(): array
    {
        if ($this->filled('range')) {
            $to = CarbonImmutable::now('UTC');

            return [$to->subDays(self::QUICK_RANGES[$this->string('range')->toString()]), $to];
        }

        $timezone = $this->displayTimezone();

        return [
            CarbonImmutable::createFromFormat('Y-m-d', $this->string('from')->toString(), $timezone)->startOfDay()->utc(),
            CarbonImmutable::createFromFormat('Y-m-d', $this->string('to')->toString(), $timezone)->endOfDay()->utc(),
        ];
    }

    public function displayTimezone(): string
    {
        return (string) config('app.display_timezone', 'UTC');
    }
}
