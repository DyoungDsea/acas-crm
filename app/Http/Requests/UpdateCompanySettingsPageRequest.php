<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCompanySettingsPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route-level 'company_admin' middleware handles authorization
    }

    public function rules(): array
    {
        return [
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'allow_partial_payments' => ['required', 'boolean'],
            'require_full_payment' => ['required', 'boolean'],
            'minimum_partial_percent' => ['nullable', 'integer', 'min:1', 'max:100'],

            // Receipt letterhead. Images only, 2 MB cap (KB here).
            'receipt_header' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'receipt_footer' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_receipt_header' => ['nullable', 'boolean'],
            'remove_receipt_footer' => ['nullable', 'boolean'],
            'receipt_note' => ['nullable', 'string', 'max:500'],
            'invoice_terms' => ['nullable', 'string', 'max:5000'],
            'default_due_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discount_limit_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }
}
