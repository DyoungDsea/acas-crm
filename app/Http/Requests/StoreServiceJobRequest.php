<?php

namespace App\Http\Requests;

use App\Models\ServiceJob;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServiceJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'contact_id' => ['required', 'exists:contacts,id'],
            'service_category_id' => ['required', 'exists:service_categories,id'],
            'service_status_id' => ['nullable', 'exists:service_statuses,id'],
            'client_site_id' => ['nullable', 'exists:client_sites,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:3000'],
            'reference' => ['nullable', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:255'],
            'priority' => ['required', Rule::in(array_keys(ServiceJob::PRIORITIES))],
            'scheduled_date' => ['nullable', 'date'],
            'target_date' => ['nullable', 'date', 'after_or_equal:scheduled_date'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'is_chargeable' => ['nullable', 'boolean'],
            'charge_amount' => ['nullable', 'numeric', 'min:0', 'required_if:is_chargeable,1'],
            'order_id' => ['nullable', 'exists:orders,id'],
        ];
    }
}
