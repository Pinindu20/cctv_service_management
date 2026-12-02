<?php

namespace App\Http\Requests\Maintenance;

use App\Models\ServiceVisit;
use Illuminate\Foundation\Http\FormRequest;

class AddVisitProgressRequest extends FormRequest
{
    public function authorize(): bool
    {
        $visit = $this->route('visit');

        return $visit instanceof ServiceVisit && ($this->user()?->can('execute', $visit) ?? false);
    }

    public function rules(): array
    {
        return [
            'note' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
