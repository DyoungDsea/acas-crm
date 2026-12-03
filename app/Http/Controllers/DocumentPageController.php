<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDocumentRequest;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Document;
use App\Models\Order;
use App\Models\Quotation;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

// Company documents: upload against a customer, lead, order or quotation,
// list, search, download. Files live on the private `local` disk and are
// only served through download(), after a company and own-only check.
// Documents are records, so there is no delete here by default; see
// destroy() (route it only to people who should have it).
class DocumentPageController extends Controller
{
    private const TYPES = [
        'contact' => Contact::class,
        'deal' => Deal::class,
        'order' => Order::class,
        'quotation' => Quotation::class,
    ];

    public function index(Request $request, Company $company)
    {
        $docs = Document::where('company_id', $company->id)
            ->when($request->query('category'), fn ($q, $c) => $q->where('category', $c))
            ->when($request->query('q'), fn ($q, $s) => $q->where('original_name', 'like', '%'.$s.'%'))
            ->with(['uploader', 'documentable'])
            ->latest()
            ->limit(1000)
            ->get()
            // a limited role only sees documents attached to records it may see
            ->filter(fn ($d) => $d->documentable && $this->mayAccess($d->documentable))
            ->values();

        return view('company.documents.index', [
            'company' => $company,
            'documents' => $docs,
            'categories' => Document::CATEGORIES,
            'filters' => $request->only(['category', 'q']),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function store(StoreDocumentRequest $request, Company $company)
    {
        $class = self::TYPES[$request->validated('attach_to')];
        $record = $class::where('company_id', $company->id)->find($request->validated('attach_id'));
        abort_unless($record && $this->mayAccess($record), 404);

        $file = $request->file('file');
        $path = $file->store("documents/{$company->id}", 'local');

        $doc = new Document;
        $doc->forceFill([
            'company_id' => $company->id,
            'documentable_type' => $class,
            'documentable_id' => $record->id,
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'uploaded_by' => auth()->id(),
            'category' => $request->validated('category'),
            'mime_type' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'note' => $request->validated('note'),
        ])->save();

        return back()->with('status', "{$doc->original_name} uploaded.");
    }

    public function download(Company $company, Document $document)
    {
        abort_unless($document->company_id === $company->id, 404);
        abort_unless($document->documentable && $this->mayAccess($document->documentable), 404);
        abort_unless(Storage::disk('local')->exists($document->file_path), 404);

        return Storage::disk('local')->download($document->file_path, $document->original_name);
    }

    public function destroy(Company $company, Document $document)
    {
        abort_unless($document->company_id === $company->id, 404);

        // Audited trait records the delete; the file itself is kept for 
        // recovery, only the record is removed.
        $document->delete();

        return back()->with('status', 'Document removed.');
    }

    // Same visibility rules as the screens for each record type.
    private function mayAccess($record): bool
    {
        if (! Access::ownOnly()) {
            return true;
        }
        $me = auth()->id();

        return match (true) {
            $record instanceof Contact => $record->assigned_to === $me,
            $record instanceof Deal => $record->owner_id === $me,
            $record instanceof Order => $record->created_by === $me,
            $record instanceof Quotation => $record->created_by === $me || $record->assigned_to === $me,
            default => false,
        };
    }
}
