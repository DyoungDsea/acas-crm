<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Replaces your existing StoreContactRequest. Fields match the
// Contacts form: the original ones (type, name, email, phone,
// address, notes, assigned_to) plus customer_type, contact_person
// and location. If your old file had extra rules (e.g. a scoped
// exists: on assigned_to) copy them across before replacing it.
class StoreContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['lead', 'customer', 'vendor', 'partner'])],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'customer_type' => ['nullable', Rule::in(['individual', 'corporate'])],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
        ];
    }
}
