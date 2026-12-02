<?php

namespace App\Http\Requests\Appointment;

use App\Models\ComplaintAppointmentProposal;
use Illuminate\Foundation\Http\FormRequest;

class RejectAppointmentProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $proposal = $this->route('proposal');

        return $proposal instanceof ComplaintAppointmentProposal
            && ($this->user()?->can('reject', $proposal) ?? false);
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }
}
