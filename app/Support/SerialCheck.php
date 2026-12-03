<?php

namespace App\Support;

use App\Models\Order;
use App\Models\ProductUnit;

// Serial-tracked products (Helion) must have a serial number assigned to
// every unit sold before the order leaves the store.
class SerialCheck
{
    // Lines of the order that still need serials: [['name' => ..., 'missing' => n, 'needed' => n], ...]
    public static function missing(Order $order): array
    {
        $items = $order->items()->with('product')->get()->filter(fn ($i) => $i->product && $i->product->tracks_serials);

        if ($items->isEmpty()) {
            return [];
        }

        $have = ProductUnit::withoutGlobalScopes()->whereIn('order_item_id', $items->pluck('id'))
            ->selectRaw('order_item_id, COUNT(*) as c')->groupBy('order_item_id')->pluck('c', 'order_item_id');

        $out = [];
        foreach ($items as $i) {
            $needed = (int) round((float) $i->quantity);
            $missing = $needed - (int) ($have[$i->id] ?? 0);
            if ($missing > 0) {
                $out[] = ['name' => $i->product->name, 'missing' => $missing, 'needed' => $needed];
            }
        }

        return $out;
    }

    public static function message(array $missing): string
    {
        $parts = array_map(fn ($m) => "{$m['name']}: {$m['missing']} of {$m['needed']} serial number(s) missing", $missing);

        return 'Assign serial numbers first (Serial units & warranty). ' . implode('; ', $parts) . '.';
    }
}
