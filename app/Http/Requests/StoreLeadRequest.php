<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'contact_id' => ['required_without:new_contact_name', 'nullable', 'exists:contacts,id'],
            'new_contact_name' => ['required_without:contact_id', 'nullable', 'string', 'max:255'],
            'new_contact_phone' => ['nullable', 'string', 'max:50'],
            'new_contact_email' => ['nullable', 'email', 'max:255'],
            'new_contact_location' => ['nullable', 'string', 'max:255'],
            'lead_source' => ['nullable', 'string', 'max:100'],
            'customer_category' => ['nullable', 'string', 'max:100'],
            'title' => ['nullable', 'string', 'max:255'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'pipeline_stage_id' => ['nullable', 'exists:pipeline_stages,id'],
            'owner_id' => ['nullable', 'exists:users,id'],
            'next_action' => ['required', 'string', 'max:255'],
            'follow_up_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'contact_id.required_without' => 'Choose an existing contact, or add a new one.',
            'new_contact_name.required_without' => 'Enter the new lead\'s name.',
            'next_action.required' => 'Every lead needs a next action.',
            'follow_up_date.required' => 'Every lead needs a follow-up date.',
        ];
    }
}
