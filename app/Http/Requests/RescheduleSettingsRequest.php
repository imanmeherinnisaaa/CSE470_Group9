<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RescheduleSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'max_proposals'    => ['required', 'integer', 'min:1', 'max:10'],
            'response_hours'   => ['required', 'integer', 'min:1', 'max:168'],
            'min_notice_hours' => ['required', 'integer', 'min:0', 'max:168'],
        ];
    }
}
