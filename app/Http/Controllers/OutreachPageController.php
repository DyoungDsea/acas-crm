<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Order;
use App\Models\OutreachBeneficiary;
use App\Models\OutreachProgramme;
use App\Models\OutreachService;
use App\Models\Product;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Outreach programmes. The sponsor (who pays) is a Contact; the people who
// receive the services are listed separately as beneficiaries, each with
// the services and quantities they received. "Invoice sponsor" adds those
// services up into one ordinary order for the sponsor.
class OutreachPageController extends Controller
{
    private const TYPES = ['pharmacy', 'agric_services'];

    public function index(Company $company)
    {
        $this->guard($company);

        $programmes = OutreachProgramme::where('company_id', $company->id)
            ->with(['sponsor', 'order'])
            ->withCount('beneficiaries')
            ->orderByDesc('programme_date')->get();

        return view('company.pharma.outreach', [
            'company' => $company,
            'programmes' => $programmes,
            'contacts' => Contact::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function show(Company $company, OutreachProgramme $programme)
    {
        $this->own($company, $programme);

        $programme->load(['sponsor', 'order', 'beneficiaries.services.product']);

        // services delivered, summed per service
        $totals = OutreachService::query()
            ->whereIn('outreach_beneficiary_id', $programme->beneficiaries->pluck('id'))
            ->select('product_id', DB::raw('SUM(quantity) as qty'), DB::raw('COUNT(DISTINCT outreach_beneficiary_id) as people'))
            ->groupBy('product_id')->with('product')->get();

        $invoiceTotal = (float) $totals->sum(fn ($t) => (float) $t->qty * (float) ($t->product->unit_price ?? 0));

        return view('company.pharma.outreach-show', [
            'company' => $company,
            'programme' => $programme,
            'totals' => $totals,
            'invoiceTotal' => $invoiceTotal,
            'services' => Product::where('company_id', $company->id)->where('is_active', true)->where('is_service', true)
                ->orderBy('name')->get(['id', 'name', 'unit_price']),
            'contacts' => Contact::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function store(Request $request, Company $company)
    {
        $this->guard($company);

        $programme = OutreachProgramme::create($this->validated($request, $company) + ['company_id' => $company->id, 'created_by' => Auth::id()]);

        return redirect()->route('company.pharma.outreach.show', ['company' => $company->slug, 'programme' => $programme->id])
            ->with('status', 'Programme created. Add the beneficiaries and the services they receive.');
    }

    public function update(Request $request, Company $company, OutreachProgramme $programme)
    {
        $this->own($company, $programme);

        $programme->update($this->validated($request, $company));

        return back()->with('status', 'Programme updated.');
    }

    // One beneficiary per line: Name, phone, age, gender (m/f), location
    public function addBeneficiaries(Request $request, Company $company, OutreachProgramme $programme)
    {
        $this->own($company, $programme);

        $data = $request->validate(['lines' => ['required', 'string', 'max:50000']]);

        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', $data['lines']) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $p = array_map('trim', preg_split('/[,\t]/', $line));
            $gender = strtolower($p[3] ?? '');
            $gender = in_array($gender, ['m', 'male'], true) ? 'male' : (in_array($gender, ['f', 'female'], true) ? 'female' : null);
            $age = isset($p[2]) && ctype_digit($p[2]) && (int) $p[2] < 130 ? (int) $p[2] : null;

            $rows[] = [
                'outreach_programme_id' => $programme->id,
                'name' => mb_substr($p[0], 0, 255),
                'phone' => ($p[1] ?? '') !== '' ? mb_substr($p[1], 0, 50) : null,
                'age' => $age,
                'gender' => $gender,
                'location' => ($p[4] ?? '') !== '' ? mb_substr($p[4], 0, 255) : null,
            ];
        }

        if (! $rows) {
            throw ValidationException::withMessages(['lines' => 'Type at least one name.']);
        }
        if (count($rows) > 500) {
            throw ValidationException::withMessages(['lines' => 'Add at most 500 people at a time.']);
        }

        foreach ($rows as $row) {
            OutreachBeneficiary::create($row);
        }

        return back()->with('status', count($rows) . ' beneficiaries added.');
    }

    public function removeBeneficiary(Company $company, OutreachProgramme $programme, OutreachBeneficiary $beneficiary)
    {
        $this->own($company, $programme);
        abort_unless($beneficiary->outreach_programme_id === $programme->id, 404);

        $beneficiary->delete(); // their recorded services go with them

        return back()->with('status', 'Beneficiary removed.');
    }

    // Record one service (and quantity) for several beneficiaries at once.
    public function addService(Request $request, Company $company, OutreachProgramme $programme)
    {
        $this->own($company, $programme);

        $data = $request->validate([
            'beneficiary_ids' => ['required', 'array', 'min:1'],
            'beneficiary_ids.*' => ['string'],
            'product_id' => ['required', 'string', Rule::exists('products', 'id')->where('company_id', $company->id)->where('is_service', true)],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'given_on' => ['nullable', 'date'],
        ]);

        $ids = $programme->beneficiaries()->whereIn('id', $data['beneficiary_ids'])->pluck('id');

        if ($ids->isEmpty()) {
            throw ValidationException::withMessages(['beneficiary_ids' => 'Pick people from this programme.']);
        }

        foreach ($ids as $id) {
            OutreachService::create([
                'outreach_beneficiary_id' => $id,
                'product_id' => $data['product_id'],
                'quantity' => $data['quantity'],
                'given_on' => $data['given_on'] ?? today(),
                'recorded_by' => Auth::id(),
            ]);
        }

        $note = $programme->order_id ? ' This programme was already invoiced; raise another invoice from Orders for these.' : '';

        return back()->with('status', "Service recorded for {$ids->count()} people." . $note);
    }

    public function removeService(Company $company, OutreachProgramme $programme, OutreachService $service)
    {
        $this->own($company, $programme);
        abort_unless($service->beneficiary && $service->beneficiary->outreach_programme_id === $programme->id, 404);

        $service->delete();

        return back()->with('status', 'Service entry removed.');
    }

    // One order for the sponsor: every service delivered x its catalogue price.
    public function invoice(Company $company, OutreachProgramme $programme)
    {
        $this->own($company, $programme);

        if (! $programme->sponsor_contact_id) {
            throw ValidationException::withMessages(['sponsor_contact_id' => 'Choose the sponsor (who pays) first.']);
        }
        if ($programme->order_id) {
            throw ValidationException::withMessages(['order' => 'This programme has already been invoiced.']);
        }

        $order = DB::transaction(function () use ($company, $programme) {
            $totals = OutreachService::query()
                ->whereIn('outreach_beneficiary_id', $programme->beneficiaries()->pluck('id'))
                ->select('product_id', DB::raw('SUM(quantity) as qty'))
                ->groupBy('product_id')->with('product')->get();

            if ($totals->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'No services have been recorded yet.']);
            }

            $total = round((float) $totals->sum(fn ($t) => (float) $t->qty * (float) $t->product->unit_price), 2);

            $order = Order::create([
                'company_id' => $company->id,
                'contact_id' => $programme->sponsor_contact_id,
                'order_number' => DocumentNumber::order($company->name),
                'total_amount' => $total,
                'discount_amount' => 0,
                'tax_amount' => 0,
                'due_date' => today()->addDays((int) ($company->paymentSetting?->default_due_days ?? 14)),
                'notes' => 'Outreach programme: ' . $programme->title,
                'created_by' => Auth::id(),
            ]);

            foreach ($totals as $t) {
                $line = round((float) $t->qty * (float) $t->product->unit_price, 2);
                $order->items()->create([
                    'product_id' => $t->product_id,
                    'description' => $t->product->name . ' — outreach: ' . $programme->title,
                    'quantity' => $t->qty,
                    'unit_price' => $t->product->unit_price,
                    'subtotal' => $line,
                ]);
            }

            $programme->update(['order_id' => $order->id]);

            return $order;
        });

        return back()->with('status', "Invoice {$order->order_number} created for the sponsor.");
    }

    public function export(Company $company, OutreachProgramme $programme)
    {
        $this->own($company, $programme);

        $programme->load('beneficiaries.services.product');

        return response()->streamDownload(function () use ($programme) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Phone', 'Gender', 'Age', 'Location', 'Services received']);
            foreach ($programme->beneficiaries as $b) {
                $svc = $b->services->map(fn ($s) => ($s->product->name ?? '') . ' x' . rtrim(rtrim((string) $s->quantity, '0'), '.'))->implode('; ');
                fputcsv($out, [$b->name, $b->phone, $b->gender, $b->age, $b->location, $svc]);
            }
            fclose($out);
        }, 'outreach-' . \Illuminate\Support\Str::slug($programme->title) . '.csv', ['Content-Type' => 'text/csv']);
    }

    private function validated(Request $request, Company $company): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'sponsor_contact_id' => ['nullable', 'string', Rule::exists('contacts', 'id')->where('company_id', $company->id)],
            'programme_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:programme_date'],
            'location' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(array_keys(OutreachProgramme::STATUSES))],
            'target_beneficiaries' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    private function guard(Company $company): void
    {
        abort_unless(in_array($company->type, self::TYPES, true), 404);
    }

    private function own(Company $company, OutreachProgramme $programme): void
    {
        $this->guard($company);
        abort_unless($programme->company_id === $company->id, 404);
    }
}
