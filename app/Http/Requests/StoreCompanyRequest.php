<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route-level EnsureSuperAdmin middleware handles authorization
    }

    public function rules(): array
    {
        $companyId = $this->route('company')?->id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique('companies', 'slug')->ignore($companyId)],
            'type' => ['nullable', 'string', 'max:100'],
            // set to the group company (e.g. ACAS Farms Limited) to make this company one of its units
            'parent_id' => ['nullable', 'string', Rule::exists('companies', 'id'), Rule::notIn(array_filter([$companyId]))],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }
}
