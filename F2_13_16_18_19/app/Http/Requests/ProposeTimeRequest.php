<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProposeTimeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // "Is this player in this match?" is checked by RescheduleService / the controller.
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'proposed_time' => ['required', 'date', 'after:now'],
        ];
    }

    public function messages(): array
    {
        return ['proposed_time.after' => 'The proposed time must be in the future.'];
    }
}
