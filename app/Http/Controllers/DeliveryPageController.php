<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Delivery;
use App\Support\SerialCheck;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Fulfilment tracking: one Delivery per order, created automatically
// when the order is saved. Staff move it through the stages here
// (Order received → Processing → Ready → Out for delivery → Delivered
// → Completed, or the collection equivalent) and may record the
// carrier, a date, notes and a proof-of-delivery photo.
//
// Delivery status is deliberately separate from payment status: an
// order can be delivered but unpaid, or paid but not yet delivered.
// Cancelling the ORDER (Orders page) cancels its delivery; a cancelled
// delivery here does not cancel the order.
class DeliveryPageController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $status = $request->query('status');

        $deliveries = Delivery::where('company_id', $company->id)
            ->with('order.contact')
            ->when($status === 'pending', fn ($q) => $q->whereNotIn('status', ['completed', 'cancelled']))
            ->when($status && $status !== 'pending' && array_key_exists($status, Delivery::LABELS), fn ($q) => $q->where('status', $status))
            ->latest()
            ->get();

        return view('company.deliveries.index', [
            'company' => $company,
            'deliveries' => $deliveries,
            'filter' => $status,
            'menu' => config('menus.company'),
            'contextLabel' => $company->name,
        ]);
    }

    public function update(Request $request, Company $company, Delivery $delivery)
    {
        abort_unless($delivery->company_id === $company->id, 404);
        abort_if($delivery->order?->status === 'void', 422, 'This order is cancelled.');

        $data = $request->validate([
            'status' => ['required', Rule::in(Delivery::statusesFor($delivery->method))],
            'carrier' => ['nullable', 'string', 'max:255'],
            'delivery_date' => ['nullable', 'date'],
            'address' => ['nullable', 'string', 'max:500'],
            'location' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'proof' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
        ]);

        // serial-tracked products (Helion) cannot leave the store without their serial numbers
        if (in_array($data['status'], ['out_for_delivery', 'delivered', 'awaiting_collection', 'completed'], true)
            && $delivery->status !== $data['status']) {
            $missing = SerialCheck::missing($delivery->order);
            if ($missing) {
                throw ValidationException::withMessages(['status' => SerialCheck::message($missing)]);
            }
        }

        if ($request->hasFile('proof')) {
            if ($delivery->proof_path) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($delivery->proof_path);
            }
            $data['proof_path'] = $request->file('proof')->store("delivery-proofs/{$company->id}", 'public');
        }
        unset($data['proof']);

        $delivery->forceFill($data + ['updated_by' => auth()->id()])->save();

        return redirect()->route('company.deliveries.index', ['company' => $company->slug])
            ->with('status', "Delivery for {$delivery->order->order_number} updated.");
    }
}
