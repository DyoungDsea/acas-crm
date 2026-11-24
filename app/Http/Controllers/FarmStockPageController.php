<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CropCycle;
use App\Models\LivestockBatch;
use App\Models\Product;
use App\Models\StockLot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Turns farm production into sellable stock, so a harvest or a
// ready flock/pond shows up on the Stock page and can be sold from
// Orders.
//
//   Crop cycle  -> one stock lot, once, for the recorded yield
//                  (rice paddy, cassava, plantain...). The cycle must
//                  be harvested; a second post is refused.
//   Livestock   -> any number of lots. Birds or fish leave the batch
//                  (quantity_current goes down by the head count) and
//                  the lot is created in the product's own unit, e.g.
//                  200 birds -> 200 "bird" lot, or 500 fish -> 740 kg.
//
// Unit cost is optional; fill it in to make the profit report mean
// something.
class FarmStockPageController extends Controller
{
    private const ALLOWED_TYPES = ['farms', 'rice', 'poultry', 'fishing', 'plantation', 'agric_services'];

    public function fromCropCycle(Request $request, Company $company, CropCycle $crop_cycle)
    {
        $this->guard($company);
        abort_unless($crop_cycle->company_id === $company->id, 404);

        $data = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'quantity' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);
        $product = $this->product($company, $data['product_id']);

        if ($crop_cycle->status !== 'harvested') {
            throw ValidationException::withMessages(['product_id' => 'Mark the crop cycle as harvested before adding it to stock.']);
        }
        if (StockLot::where('crop_cycle_id', $crop_cycle->id)->exists()) {
            throw ValidationException::withMessages(['product_id' => 'This harvest has already been added to stock.']);
        }

        $quantity = round((float) $data['quantity'], 2);

        StockLot::create([
            'company_id' => $company->id,
            'product_id' => $product->id,
            'crop_cycle_id' => $crop_cycle->id,
            'reference' => "Harvest: {$crop_cycle->plot_label}",
            'quantity_received' => $quantity,
            'quantity_remaining' => $quantity,
            'unit_cost' => $data['unit_cost'] ?? null,
            'received_at' => $crop_cycle->harvested_at ?? now()->toDateString(),
            'status' => 'active',
        ]);

        return redirect()->route('company.crop-cycles.index', ['company' => $company->slug])
            ->with('status', "{$quantity} of {$product->name} added to stock from {$crop_cycle->plot_label}.");
    }

    public function fromLivestockBatch(Request $request, Company $company, LivestockBatch $livestock_batch)
    {
        $this->guard($company);
        abort_unless($livestock_batch->company_id === $company->id, 404);

        $data = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'head_count' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);
        $product = $this->product($company, $data['product_id']);

        DB::transaction(function () use ($data, $company, $livestock_batch, $product) {
            $batch = LivestockBatch::lockForUpdate()->find($livestock_batch->id);

            if ((int) $data["head_count"] > (int) $batch->quantity_current) {
                throw ValidationException::withMessages([
                    'head_count' => "Only {$batch->quantity_current} left in {$batch->batch_label}.",
                ]);
            }

            $batch->quantity_current = (int) $batch->quantity_current - (int) $data["head_count"];
            if ((int) $batch->quantity_current === 0 && $batch->status === 'active') {
                $batch->status = 'sold';
            }
            $batch->save();

            $quantity = round((float) $data['quantity'], 2);

            StockLot::create([
                'company_id' => $company->id,
                'product_id' => $product->id,
                'livestock_batch_id' => $batch->id,
                'reference' => "From batch {$batch->batch_label} ({$data['head_count']} head)",
                'quantity_received' => $quantity,
                'quantity_remaining' => $quantity,
                'unit_cost' => $data['unit_cost'] ?? null,
                'received_at' => now()->toDateString(),
                'status' => 'active',
            ]);
        });

        return redirect()->route('company.livestock-batches.index', ['company' => $company->slug])
            ->with('status', "{$data['head_count']} moved from {$livestock_batch->batch_label} to stock.");
    }

    private function guard(Company $company): void
    {
        abort_unless(in_array($company->type, self::ALLOWED_TYPES, true), 404);
    }

    // The request's bare exists: rule doesn't check ownership.
    private function product(Company $company, string $id): Product
    {
        return Product::where('company_id', $company->id)->where('is_active', true)->findOrFail($id);
    }
}
