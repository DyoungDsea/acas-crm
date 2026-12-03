<?php

namespace App\Http\Controllers;

use App\Models\ClientVehicle;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\ServiceJob;
use App\Models\ServiceJobLine;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// Job card for a workshop job: the vehicle, parts used, labour, and billing the lot as one order.
class JobCardPageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $this->guard($company);

        $jobs = ServiceJob::where('company_id', $company->id)->with(['contact:id,name', 'status', 'vehicle', 'lines', 'assignee:id,name'])
            ->latest()->paginate(30);

        return view('company.fleet.jobcards', [
            'company' => $company, 'jobs' => $jobs,
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function show(Company $company, string $job)
    {
        $this->guard($company);
        $j = $this->find($company, $job);
        $j->load(['contact', 'status', 'vehicle', 'lines.product', 'assignee', 'order']);

        return view('company.fleet.jobcard', [
            'company' => $company, 'job' => $j,
            'vehicles' => ClientVehicle::where('company_id', $company->id)->orderBy('make')->get(),
            'products' => Product::where('company_id', $company->id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'unit_price']),
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function setVehicle(Request $request, Company $company, string $job)
    {
        $this->guard($company);
        $j = $this->find($company, $job);

        $d = $request->validate(['client_vehicle_id' => ['nullable', 'string'], 'odometer' => ['nullable', 'integer', 'min:0', 'max:9999999']]);
        if (! empty($d['client_vehicle_id'])) {
            abort_unless(ClientVehicle::where('company_id', $company->id)->whereKey($d['client_vehicle_id'])->exists(), 422);
        }
        $j->update(['client_vehicle_id' => $d['client_vehicle_id'] ?: null, 'odometer' => $d['odometer'] ?? null]);

        // keep the register's mileage current
        if ($j->client_vehicle_id && ! empty($d['odometer'])) {
            ClientVehicle::where('id', $j->client_vehicle_id)->where(fn ($q) => $q->whereNull('odometer')->orWhere('odometer', '<', $d['odometer']))->update(['odometer' => $d['odometer']]);
        }

        return back()->with('status', 'Vehicle saved on the job card.');
    }

    public function addLine(Request $request, Company $company, string $job)
    {
        $this->guard($company);
        $j = $this->find($company, $job);
        abort_if($j->order_id, 422, 'This job card has been billed, so lines can no longer change.');

        $d = $request->validate([
            'kind' => ['required', Rule::in(['part', 'labour'])],
            'product_id' => ['nullable', 'string'],
            'description' => ['nullable', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'unit_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        $price = $d['unit_price'] ?? null;
        $desc = trim((string) ($d['description'] ?? ''));
        if (! empty($d['product_id'])) {
            $p = Product::where('company_id', $company->id)->whereKey($d['product_id'])->firstOrFail();
            $desc = $desc !== '' ? $desc : $p->name;
            $price = $price ?? $p->unit_price;
        } else {
            $d['product_id'] = null;
        }
        if ($desc === '' || $price === null) {
            return back()->withErrors(['description' => 'Give a description and a price, or pick a product.'])->withInput();
        }

        $j->lines()->create(['kind' => $d['kind'], 'product_id' => $d['product_id'], 'description' => $desc, 'quantity' => $d['quantity'], 'unit_price' => $price]);

        return back()->with('status', ucfirst($d['kind']).' added.');
    }

    public function removeLine(Company $company, string $job, int $line)
    {
        $this->guard($company);
        $j = $this->find($company, $job);
        abort_if($j->order_id, 422, 'This job card has been billed.');
        $j->lines()->whereKey($line)->delete();

        return back()->with('status', 'Line removed.');
    }

    // Turn the parts and labour into one order for the customer.
    public function bill(Company $company, string $job)
    {
        $this->guard($company);

        $order = DB::transaction(function () use ($company, $job) {
            $j = ServiceJob::where('company_id', $company->id)->whereKey($job)->lockForUpdate()->firstOrFail();
            abort_if($j->order_id, 422, 'This job card was already billed.');
            abort_unless($j->contact_id, 422, 'The job needs a customer.');
            $j->load('lines');
            abort_if($j->lines->isEmpty(), 422, 'Add at least one part or labour line first.');

            $total = round($j->lines->sum(fn ($l) => $l->total()), 2);
            $order = Order::create([
                'company_id' => $company->id,
                'contact_id' => $j->contact_id,
                'order_number' => DocumentNumber::order($company->name),
                'total_amount' => $total,
                'discount_amount' => 0,
                'notes' => "Job card {$j->job_number}".($j->vehicle ? ' · '.$j->vehicle->label() : ''),
                'created_by' => auth()->id(),
            ]);
            foreach ($j->lines as $l) {
                $order->items()->create([
                    'product_id' => $l->product_id,
                    'description' => ($l->kind === 'labour' ? 'Labour: ' : '').$l->description,
                    'quantity' => $l->quantity,
                    'unit_price' => $l->unit_price,
                    'subtotal' => $l->total(),
                ]);
            }
            $j->update(['order_id' => $order->id, 'is_chargeable' => true, 'charge_amount' => $total]);

            return $order;
        });

        return back()->with('status', "Billed on order {$order->order_number}. Record the payment on the Payments page.");
    }

    private function guard(Company $company): void
    {
        abort_unless($company->type === 'automotive', 404);
    }

    private function find(Company $company, string $id): ServiceJob
    {
        return ServiceJob::where('company_id', $company->id)->whereKey($id)->firstOrFail();
    }
}
