<?php

namespace App\Http\Requests;

use App\Models\Document;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware does the permission check
    }

    public function rules(): array
    {
        return [
            'attach_to' => ['required', Rule::in(['contact', 'deal', 'order', 'quotation'])],
            'attach_id' => ['required', 'string', 'max:40'],
            'category' => ['required', Rule::in(array_keys(Document::CATEGORIES))],
            'note' => ['nullable', 'string', 'max:255'],
            // 10 MB; office documents, PDFs and images only
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,csv,txt'],
        ];
    }
}
