<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Contact;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

// Import/export shipments with a document checklist. Customs agents and
// freight forwarders are vendor contacts.
class ShipmentPageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $this->guard($company);

        $q = Shipment::where('company_id', $company->id)->with(['supplier', 'agent', 'purchaseOrder', 'documents'])->latest();
        if ($request->filled('status') && isset(Shipment::STATUSES[$request->status])) {
            $q->where('status', $request->status);
        }

        return view('company.kezong.shipments', [
            'company' => $company,
            'shipments' => $q->paginate(25)->withQueryString(),
            'vendors' => $this->vendors($company),
            'pos' => PurchaseOrder::where('company_id', $company->id)->where('status', '!=', 'cancelled')->latest()->get(['id', 'po_number']),
            'statuses' => Shipment::STATUSES, 'docTypes' => Shipment::DOC_TYPES,
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function store(Request $request, Company $company)
    {
        $this->guard($company);
        $data = $this->validated($request);
        $this->checkOwnership($company, $data);

        $s = Shipment::create($data + [
            'company_id' => $company->id,
            'reference' => DocumentNumber::shipment($company->name),
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('company.shipments.show', ['company' => $company->slug, 'shipment' => $s->id])
            ->with('status', "Shipment {$s->reference} created.");
    }

    public function show(Company $company, string $shipment)
    {
        $this->guard($company);
        $s = $this->find($company, $shipment);
        $s->load(['supplier', 'agent', 'purchaseOrder', 'documents']);

        return view('company.kezong.shipment-show', [
            'company' => $company, 's' => $s,
            'vendors' => $this->vendors($company),
            'pos' => PurchaseOrder::where('company_id', $company->id)->where('status', '!=', 'cancelled')->latest()->get(['id', 'po_number']),
            'statuses' => Shipment::STATUSES, 'docTypes' => Shipment::DOC_TYPES,
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function update(Request $request, Company $company, string $shipment)
    {
        $this->guard($company);
        $s = $this->find($company, $shipment);
        $data = $this->validated($request);
        $this->checkOwnership($company, $data);
        $s->update($data);

        return back()->with('status', 'Shipment updated.');
    }

    public function upload(Request $request, Company $company, string $shipment)
    {
        $this->guard($company);
        $s = $this->find($company, $shipment);

        $request->validate([
            'doc_type' => ['required', Rule::in(array_keys(Shipment::DOC_TYPES))],
            'file' => ['required', 'file', 'max:15360', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,csv,txt'],
        ]);

        $file = $request->file('file');
        $path = $file->store("shipments/{$company->id}/{$s->id}", 'local');
        $s->documents()->create([
            'doc_type' => $request->doc_type,
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'uploaded_by' => auth()->id(),
        ]);

        return back()->with('status', 'Document uploaded.');
    }

    public function download(Company $company, string $shipment, string $doc)
    {
        $this->guard($company);
        $s = $this->find($company, $shipment);
        $d = $s->documents()->whereKey($doc)->firstOrFail();
        abort_unless(Storage::disk('local')->exists($d->file_path), 404);

        return Storage::disk('local')->download($d->file_path, $d->original_name);
    }

    public function destroyDoc(Company $company, string $shipment, string $doc)
    {
        $this->guard($company);
        $s = $this->find($company, $shipment);
        $d = $s->documents()->whereKey($doc)->firstOrFail();
        Storage::disk('local')->delete($d->file_path);
        $d->delete();

        return back()->with('status', 'Document removed.');
    }

    // ---- helpers ---------------------------------------------------------

    private function validated(Request $request): array
    {
        return $request->validate([
            'purchase_order_id' => ['nullable', 'string'],
            'supplier_contact_id' => ['nullable', 'string'],
            'agent_contact_id' => ['nullable', 'string'],
            'direction' => ['required', Rule::in(['import', 'export'])],
            'origin_country' => ['nullable', 'string', 'max:80'],
            'destination' => ['nullable', 'string', 'max:120'],
            'status' => ['required', Rule::in(array_keys(Shipment::STATUSES))],
            'eta' => ['nullable', 'date'],
            'arrived_on' => ['nullable', 'date'],
            'bl_number' => ['nullable', 'string', 'max:80'],
            'container_no' => ['nullable', 'string', 'max:80'],
            'customs_status' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    private function checkOwnership(Company $company, array $data): void
    {
        foreach (['supplier_contact_id', 'agent_contact_id'] as $k) {
            if (! empty($data[$k])) {
                abort_unless(Contact::where('company_id', $company->id)->whereKey($data[$k])->exists(), 422);
            }
        }
        if (! empty($data['purchase_order_id'])) {
            abort_unless(PurchaseOrder::where('company_id', $company->id)->whereKey($data['purchase_order_id'])->exists(), 422);
        }
    }

    private function guard(Company $company): void
    {
        abort_unless($company->type === 'trading', 404);
    }

    private function find(Company $company, string $id): Shipment
    {
        return Shipment::where('company_id', $company->id)->whereKey($id)->firstOrFail();
    }

    private function vendors(Company $company)
    {
        return Contact::where('company_id', $company->id)->whereIn('type', ['vendor', 'partner'])->orderBy('name')->get(['id', 'name']);
    }
}
