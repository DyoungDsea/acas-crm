<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Product;
use App\Models\StockLot;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Helion's extra product details (model, capacity, battery, charging,
// reorder level, warranty length, serial tracking, installation option),
// edited here so your existing product screen is untouched.
class HelionProductPageController extends Controller
{
    public function index(Company $company)
    {
        $products = Product::where('company_id', $company->id)->orderBy('name')->get();

        $inStock = StockLot::where('company_id', $company->id)->where('status', 'active')
            ->selectRaw('product_id, SUM(quantity_remaining) as qty')->groupBy('product_id')->pluck('qty', 'product_id');

        return view('company.helion.products', [
            'company' => $company,
            'products' => $products,
            'inStock' => $inStock,
            'modes' => ['none' => 'No installation', 'included' => 'Included in price', 'optional' => 'Optional extra', 'separate' => 'Separate service'],
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function update(Request $request, Company $company, Product $product)
    {
        abort_unless($product->company_id === $company->id, 404);

        $data = $request->validate([
            'model_code' => ['nullable', 'string', 'max:80'],
            'capacity_kw' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'battery_type' => ['nullable', 'string', 'max:80'],
            'charging_options' => ['nullable', 'string', 'max:120'],
            'spec_notes' => ['nullable', 'string', 'max:2000'],
            'reorder_level' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'warranty_months' => ['nullable', 'integer', 'min:0', 'max:240'],
            'installation_mode' => ['required', Rule::in(['none', 'included', 'optional', 'separate'])],
            'installation_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);

        // Switching serial tracking off while units are in stock would leave
        // serials that nothing refers to, so it is blocked.
        $track = $request->boolean('tracks_serials');
        if (! $track && $product->tracks_serials && $product->units()->where('status', '!=', 'sold')->exists()) {
            return back()->withErrors(['tracks_serials' => 'This product still has serial-numbered units in stock or faulty. Sell or clear them first.']);
        }

        $product->update([...$data, 'tracks_serials' => $track]);

        return back()->with('status', "{$product->name} updated.");
    }
}
