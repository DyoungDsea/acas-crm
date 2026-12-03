<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\ProcessingRun;
use App\Models\Product;
use App\Models\StockLot;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Processing for the ACAS Farms units: raw stock goes in (FIFO), finished stock comes out,
// and the cost of the raw stock plus the processing cost is carried onto the finished goods.
class ProcessingRunPageController extends Controller
{
    public function index(Company $company)
    {
        $this->guard($company);

        // raw stock on hand, so the form can show what is available
        $onHand = StockLot::where('company_id', $company->id)->where('status', 'active')
            ->selectRaw('product_id, SUM(quantity_remaining) as total')->groupBy('product_id')->pluck('total', 'product_id');

        return view('company.processing.index', [
            'company' => $company,
            'runs' => ProcessingRun::where('company_id', $company->id)->with(['input', 'outputs.product', 'creator:id,name'])->latest('run_date')->latest()->paginate(20),
            'products' => Product::where('company_id', $company->id)->where('is_active', true)->where('is_service', false)->orderBy('name')->get(['id', 'name']),
            'onHand' => $onHand,
            'menu' => config('menus.company'), 'contextLabel' => $company->name,
        ]);
    }

    public function store(Request $request, Company $company)
    {
        $this->guard($company);

        $d = $request->validate([
            'input_product_id' => ['required', 'string'],
            'input_quantity' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'processing_cost' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
            'run_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'outputs' => ['required', 'array', 'min:1'],
            'outputs.*.product_id' => ['nullable', 'string'],
            'outputs.*.quantity' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'outputs.*.kind' => ['nullable', 'in:main,byproduct'],
        ]);

        abort_unless(Product::where('company_id', $company->id)->whereKey($d['input_product_id'])->exists(), 422);

        $outputs = [];
        foreach ($d['outputs'] as $o) {
            if (empty($o['product_id']) || empty($o['quantity'])) {
                continue;
            }
            abort_unless(Product::where('company_id', $company->id)->whereKey($o['product_id'])->exists(), 422);
            $outputs[] = ['product_id' => $o['product_id'], 'quantity' => round((float) $o['quantity'], 2), 'kind' => $o['kind'] ?? 'main'];
        }
        if (! collect($outputs)->contains('kind', 'main')) {
            throw ValidationException::withMessages(['outputs' => 'Add at least one main output (the finished product).']);
        }

        $run = DB::transaction(function () use ($company, $d, $outputs) {
            $cost = $this->drawInput($company, $d['input_product_id'], round((float) $d['input_quantity'], 2));
            $processing = round((float) ($d['processing_cost'] ?? 0), 2);
            $totalCost = round($cost + $processing, 2);

            $run = ProcessingRun::create([
                'company_id' => $company->id,
                'run_number' => DocumentNumber::processingRun($company->name),
                'input_product_id' => $d['input_product_id'],
                'input_quantity' => $d['input_quantity'],
                'input_cost' => $cost,
                'processing_cost' => $processing,
                'run_date' => $d['run_date'],
                'notes' => $d['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);

            // the whole cost lands on the main outputs, shared by quantity; by-products carry none
            $mainQty = collect($outputs)->where('kind', 'main')->sum('quantity');
            $unitCost = $mainQty > 0 ? round($totalCost / $mainQty, 2) : 0;

            foreach ($outputs as $o) {
                $uc = $o['kind'] === 'main' ? $unitCost : 0;
                $run->outputs()->create($o + ['unit_cost' => $uc]);
                StockLot::create([
                    'company_id' => $company->id,
                    'product_id' => $o['product_id'],
                    'reference' => $run->run_number,
                    'quantity_received' => $o['quantity'],
                    'quantity_remaining' => $o['quantity'],
                    'unit_cost' => $uc,
                    'received_at' => $d['run_date'],
                    'status' => 'active',
                ]);
            }

            return $run;
        });

        return back()->with('status', "Processing run {$run->run_number} saved. Finished stock added at ".formatNaira($run->outputs->firstWhere('kind', 'main')->unit_cost ?? 0, 2).' per unit.');
    }

    // Takes the quantity from the oldest active lots first; returns the cost of what was taken.
    private function drawInput(Company $company, string $productId, float $qty): float
    {
        $lots = StockLot::where('company_id', $company->id)->where('product_id', $productId)
            ->where('status', 'active')->where('quantity_remaining', '>', 0)
            ->orderBy('received_at')->orderBy('created_at')->lockForUpdate()->get();

        $remaining = $qty;
        $cost = 0.0;
        foreach ($lots as $lot) {
            if ($remaining <= 0) {
                break;
            }
            $take = min(round((float) $lot->quantity_remaining, 2), $remaining);
            $lot->quantity_remaining = round((float) $lot->quantity_remaining - $take, 2);
            if ($lot->quantity_remaining <= 0) {
                $lot->status = 'depleted';
            }
            $lot->save();
            $cost += $take * (float) $lot->unit_cost;
            $remaining = round($remaining - $take, 2);
        }

        if ($remaining > 0) {
            $have = round($qty - $remaining, 2);
            throw ValidationException::withMessages(['input_quantity' => "Not enough raw stock: only {$have} available of the {$qty} needed."]);
        }

        return round($cost, 2);
    }

    private function guard(Company $company): void
    {
        abort_unless(in_array($company->type, Company::FARM_UNIT_TYPES, true), 404);
    }
}
