<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

// Extends the shared StoreOrderRequest instead of editing it, because
// Api\OrderController uses that one too and the API has no "create a
// contact while placing the order" concept.
//
// On the Orders page the person either picks an existing customer or
// types a new one in. The form disables whichever half isn't in use,
// so only one of contact_id / new_contact_name normally arrives — the
// required_without rules make sure at least one does.
//
// Quantities are decimals here (kg, crates, birds...). Pharmacy still
// sells whole units, so for pharmacy the rule is tightened back to an
// integer. $this->route('company') is the company in the URL.
class StoreOrderPageRequest extends StoreOrderRequest
{
    public function rules(): array
    {
        $company = $this->route('company');
        $quantityRule = $company && $company->type === 'pharmacy'
            ? ['required', 'integer', 'min:1']
            : ['required', 'numeric', 'min:0.01', 'max:9999999'];

        return array_merge(parent::rules(), [
            'items.*.quantity' => $quantityRule,

            'contact_id' => ['required_without:new_contact_name', 'nullable', 'exists:contacts,id'],
            'new_contact_name' => ['required_without:contact_id', 'nullable', 'string', 'max:255'],
            'new_contact_type' => ['nullable', Rule::in(['individual', 'corporate'])],
            'new_contact_person' => ['nullable', 'string', 'max:255'],
            'new_contact_phone' => ['nullable', 'string', 'max:50'],
            'new_contact_email' => ['nullable', 'email', 'max:255'],
            'new_contact_location' => ['nullable', 'string', 'max:255'],

            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],

            'delivery_method' => ['required', Rule::in(['delivery', 'collection'])],
            'delivery_address' => ['nullable', 'string', 'max:255'],
            'delivery_location' => ['nullable', 'string', 'max:255'],
            'delivery_date' => ['nullable', 'date'],
        ]);
    }

    public function messages(): array
    {
        return [
            'contact_id.required_without' => 'Choose a customer, or add a new one.',
            'new_contact_name.required_without' => 'Enter the new customer\'s name.',
            'items.*.quantity.min' => 'Quantity must be greater than zero.',
        ];
    }
}
