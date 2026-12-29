<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ConfigureLedgerRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Role and ownership are enforced by the route middleware and LedgerController.
        return $this->user() !== null;
    }

    /** The form sends "50, 30, 20"; turn it into an array before validation. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('percentages_text'))) {
            $parts = array_filter(array_map('trim', explode(',', $this->input('percentages_text'))), fn ($p) => $p !== '');

            $this->merge(['percentages' => array_values($parts)]);
        }
    }

    public function rules(): array
    {
        return [
            'prize_pool'    => ['required', 'integer', 'min:1', 'max:100000000'],
            'prize_type'    => ['required', 'in:prize,points'],
            'percentages'   => ['required', 'array', 'min:1', 'max:16'],
            'percentages.*' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $percentages = $this->input('percentages', []);

            if (is_array($percentages) && array_sum(array_map('intval', $percentages)) !== 100) {
                $validator->errors()->add('percentages', 'Percentages must add up to exactly 100.');
            }
        });
    }
}
