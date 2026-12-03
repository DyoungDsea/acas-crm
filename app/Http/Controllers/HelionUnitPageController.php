<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\ServiceJob;
use App\Models\StockLot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Serial-numbered units for products that track them (Helion's solar
// generators). Receiving creates the stock lot AND the units together, so
// stock quantity and serial list start in step. A sale draws stock as usual;
// "Assign serials" then ties specific units to the order line, records the
// handover date and works out the warranty expiry from the product.
//
// Not handled: customer returns put back into stock (stock lots are only
// reduced by sales). A returned unit is marked faulty and kept on record.
class HelionUnitPageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $view = $request->query('view', 'in_stock');
        $today = now()->startOfDay();

        $base = ProductUnit::where('company_id', $company->id);

        $units = (clone $base)
            ->when($view === 'in_stock', fn ($q) => $q->where('status', 'in_stock'))
            ->when($view === 'faulty', fn ($q) => $q->where('status', 'faulty'))
            ->when($view === 'sold', fn ($q) => $q->where('status', 'sold'))
            ->when($view === 'warranty', fn ($q) => $q->whereNotNull('warranty_expires_at')->where('status', '!=', 'in_stock')
                ->whereDate('warranty_expires_at', '<=', $today->copy()->addDays(60)))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('serial', 'like', "%{$s}%")
                ->orWhereHas('contact', fn ($c) => $c->where('name', 'like', "%{$s}%"))))
            ->with(['product', 'contact', 'orderItem.order'])
            ->orderBy($view === 'warranty' ? 'warranty_expires_at' : 'created_at', $view === 'warranty' ? 'asc' : 'desc')
            ->limit(1000)->get();

        $jobCounts = ServiceJob::where('company_id', $company->id)
            ->whereIn('reference', $units->pluck('serial'))
            ->selectRaw('reference, COUNT(*) as n')->groupBy('reference')->pluck('n', 'reference');

        $tracked = Product::where('company_id', $company->id)->where('tracks_serials', true)->orderBy('name')->get();

        // stock lots vs serial list, per tracked product
        $lotQty = StockLot::where('company_id', $company->id)->where('status', 'active')
            ->selectRaw('product_id, SUM(quantity_remaining) as qty')->groupBy('product_id')->pluck('qty', 'product_id');
        $unitQty = (clone $base)->where('status', 'in_stock')->selectRaw('product_id, COUNT(*) as n')->groupBy('product_id')->pluck('n', 'product_id');
        $mismatch = $tracked->filter(fn ($p) => (int) round((float) ($lotQty[$p->id] ?? 0)) !== (int) ($unitQty[$p->id] ?? 0))
            ->map(fn ($p) => ['name' => $p->name, 'stock' => (float) ($lotQty[$p->id] ?? 0), 'serials' => (int) ($unitQty[$p->id] ?? 0)])->values();

        $low = Product::where('company_id', $company->id)->whereNotNull('reorder_level')->orderBy('name')->get()
            ->filter(fn ($p) => (float) ($lotQty[$p->id] ?? 0) <= (float) $p->reorder_level)
            ->map(fn ($p) => ['name' => $p->name, 'stock' => (float) ($lotQty[$p->id] ?? 0), 'reorder' => (float) $p->reorder_level])->values();

        // order lines that still need serials
        $assigned = (clone $base)->whereNotNull('order_item_id')->selectRaw('order_item_id, COUNT(*) as n')->groupBy('order_item_id')->pluck('n', 'order_item_id');
        $pending = OrderItem::whereHas('order', fn ($q) => $q->where('company_id', $company->id)->where('status', '!=', 'void'))
            ->whereIn('product_id', $tracked->pluck('id'))
            ->with(['order.contact', 'product'])->get()
            ->map(fn ($i) => ['item' => $i, 'missing' => (int) round((float) $i->quantity) - (int) ($assigned[$i->id] ?? 0)])
            ->filter(fn ($r) => $r['missing'] > 0)->values();

        return view('company.helion.units', [
            'company' => $company,
            'units' => $units,
            'view' => $view,
            'jobCounts' => $jobCounts,
            'tracked' => $tracked,
            'available' => (clone $base)->where('status', 'in_stock')->orderBy('serial')->get(['id', 'product_id', 'serial']),
            'pending' => $pending,
            'mismatch' => $mismatch,
            'low' => $low,
            'cards' => [
                'in_stock' => (clone $base)->where('status', 'in_stock')->count(),
                'sold' => (clone $base)->where('status', 'sold')->count(),
                'faulty' => (clone $base)->where('status', 'faulty')->count(),
                'expiring' => (clone $base)->where('status', '!=', 'in_stock')->whereNotNull('warranty_expires_at')
                    ->whereDate('warranty_expires_at', '>=', $today)->whereDate('warranty_expires_at', '<=', $today->copy()->addDays(60))->count(),
            ],
            'suppliers' => Contact::where('company_id', $company->id)->orderBy('name')->get(['id', 'name']),
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    // Receive stock with its serial numbers.
    public function receive(Request $request, Company $company)
    {
        $data = $request->validate([
            'product_id' => ['required', 'string'],
            'vendor_contact_id' => ['nullable', 'string'],
            'reference' => ['nullable', 'string', 'max:100'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'received_at' => ['required', 'date'],
            'serials' => ['required', 'string', 'max:50000'],
        ]);

        $product = Product::where('company_id', $company->id)->where('tracks_serials', true)->find($data['product_id']);
        if (! $product) {
            throw ValidationException::withMessages(['product_id' => 'Choose a product that has serial tracking switched on (Helion product details).']);
        }
        if (! empty($data['vendor_contact_id'])) {
            abort_unless(Contact::where('id', $data['vendor_contact_id'])->where('company_id', $company->id)->exists(), 422);
        }

        // one serial per line, commas or semicolons also accepted
        $serials = collect(preg_split('/[\r\n,;]+/', $data['serials']))->map(fn ($s) => trim($s))->filter()->values();
        if ($serials->isEmpty() || $serials->count() > 500) {
            throw ValidationException::withMessages(['serials' => 'Enter between 1 and 500 serial numbers.']);
        }
        if ($serials->contains(fn ($s) => mb_strlen($s) > 120)) {
            throw ValidationException::withMessages(['serials' => 'A serial number is longer than 120 characters.']);
        }
        $dupes = $serials->duplicates()->unique();
        if ($dupes->isNotEmpty()) {
            throw ValidationException::withMessages(['serials' => 'Repeated in your list: '.$dupes->take(5)->implode(', ')]);
        }
        $existing = ProductUnit::where('company_id', $company->id)->whereIn('serial', $serials)->pluck('serial');
        if ($existing->isNotEmpty()) {
            throw ValidationException::withMessages(['serials' => 'Already on record: '.$existing->take(5)->implode(', ')]);
        }

        DB::transaction(function () use ($company, $product, $data, $serials) {
            $lot = StockLot::create([
                'company_id' => $company->id,
                'product_id' => $product->id,
                'vendor_contact_id' => $data['vendor_contact_id'] ?? null,
                'reference' => $data['reference'] ?? null,
                'quantity_received' => $serials->count(),
                'quantity_remaining' => $serials->count(),
                'unit_cost' => $data['unit_cost'] ?? null,
                'received_at' => $data['received_at'],
                'status' => 'active',
            ]);

            foreach ($serials as $serial) {
                (new ProductUnit)->forceFill([
                    'company_id' => $company->id, 'product_id' => $product->id, 'stock_lot_id' => $lot->id,
                    'serial' => $serial, 'status' => 'in_stock',
                ])->save();
            }
        });

        return $this->back($company, "{$serials->count()} × {$product->name} received with serial numbers.");
    }

    // Tie specific units to a sold order line.
    public function assign(Request $request, Company $company)
    {
        $data = $request->validate([
            'order_item_id' => ['required', 'string'],
            'unit_ids' => ['required', 'array', 'min:1'],
            'unit_ids.*' => ['string'],
            'handover_date' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $item = OrderItem::with(['order', 'product'])->findOrFail($data['order_item_id']);
        $order = $item->order;
        abort_unless($order && $order->company_id === $company->id, 404);
        abort_if($order->status === 'void', 422, 'This order was cancelled.');
        abort_unless($item->product?->tracks_serials, 422, 'This product does not track serial numbers.');

        DB::transaction(function () use ($data, $item, $order, $company) {
            $already = ProductUnit::where('order_item_id', $item->id)->count();
            $room = (int) round((float) $item->quantity) - $already;
            if (count($data['unit_ids']) > $room) {
                throw ValidationException::withMessages(['unit_ids' => "Only {$room} more serial(s) are needed for this line."]);
            }

            $units = ProductUnit::where('company_id', $company->id)->where('product_id', $item->product_id)
                ->where('status', 'in_stock')->whereIn('id', $data['unit_ids'])->lockForUpdate()->get();
            if ($units->count() !== count(array_unique($data['unit_ids']))) {
                throw ValidationException::withMessages(['unit_ids' => 'One or more of those serials is not in stock for this product.']);
            }

            $months = $item->product->warranty_months;
            $handover = \Carbon\Carbon::parse($data['handover_date']);

            foreach ($units as $u) {
                $u->forceFill([
                    'status' => 'sold', 'order_item_id' => $item->id, 'contact_id' => $order->contact_id,
                    'sold_at' => now(), 'handover_date' => $handover->toDateString(),
                    'warranty_expires_at' => $months ? $handover->copy()->addMonthsNoOverflow($months)->toDateString() : null,
                ])->save();
            }

            (new Activity)->forceFill([
                'company_id' => $company->id, 'subject_type' => Order::class, 'subject_id' => $order->id,
                'type' => 'note', 'user_id' => auth()->id(), 'occurred_at' => now(),
                'description' => 'Serials assigned to '.$item->product->name.': '.$units->pluck('serial')->implode(', ').'.',
            ])->save();
        });

        return $this->back($company, 'Serial numbers assigned.');
    }

    // in_stock <-> faulty only. Sold units keep their customer and warranty.
    public function status(Request $request, Company $company, ProductUnit $unit)
    {
        abort_unless($unit->company_id === $company->id, 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(['faulty', 'in_stock', 'sold'])],
            'notes' => ['nullable', 'string', 'max:255', Rule::requiredIf($request->input('status') === 'faulty')],
        ]);

        // A sold unit cannot become "in stock" again from here: stock lots do not take returns.
        if ($data['status'] === 'in_stock' && $unit->order_item_id) {
            throw ValidationException::withMessages(['status' => 'A unit that was sold cannot go back into stock here.']);
        }
        if ($data['status'] === 'sold' && ! $unit->order_item_id) {
            throw ValidationException::withMessages(['status' => 'Use Assign serials to sell a unit.']);
        }

        $unit->forceFill(['status' => $data['status'], 'notes' => $data['notes'] ?? $unit->notes])->save();

        return $this->back($company, "{$unit->serial} marked ".str_replace('_', ' ', $data['status']).'.');
    }

    private function back(Company $company, string $message)
    {
        return redirect()->route('company.helion.units.index', ['company' => $company->slug])->with('status', $message);
    }
}
