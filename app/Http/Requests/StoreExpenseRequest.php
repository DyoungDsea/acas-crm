<?php

namespace App\Http\Requests;

use App\Models\Expense;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'expense_date' => ['required', 'date', 'before_or_equal:today'],
            'category' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'payment_method' => ['nullable', Rule::in(array_keys(Expense::METHODS))],
            'reference' => ['nullable', 'string', 'max:100'],
            'payee_contact_id' => ['nullable', 'exists:contacts,id'],
            'order_id' => ['nullable', 'exists:orders,id'],
        ];
    }
}
