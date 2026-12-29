<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The organizer confirms the final placements: placements[1] = entry id of 1st place, and so on.
 */
class DistributeLedgerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'placements'   => ['required', 'array'],
            'placements.*' => ['nullable', 'integer'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $slots = $this->slots();
            $filled = array_values(array_filter($slots, fn ($v) => $v !== null && $v !== ''));

            if ($filled === []) {
                $validator->errors()->add('placements', 'Choose at least the 1st place.');

                return;
            }

            $seenBlank = false;
            foreach ($slots as $value) {
                if ($value === null || $value === '') {
                    $seenBlank = true;
                } elseif ($seenBlank) {
                    $validator->errors()->add('placements', 'Fill the placements in order, without gaps.');
                    break;
                }
            }

            if (count($filled) !== count(array_unique($filled))) {
                $validator->errors()->add('placements', 'The same participant cannot take two placements.');
            }
        });
    }

    /** @return array<int, mixed> placement number => submitted value, in placement order */
    private function slots(): array
    {
        $placements = (array) $this->input('placements', []);
        ksort($placements, SORT_NUMERIC);

        return $placements;
    }

    /** @return int[] entry ids, 1st place first */
    public function rankedEntryIds(): array
    {
        return array_map('intval', array_values(array_filter(
            $this->slots(),
            fn ($v) => $v !== null && $v !== ''
        )));
    }
}
