<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Document;
use App\Models\Order;
use App\Models\Quotation;
use Illuminate\Support\Collection;

// Builds one chronological history for a customer: logged calls, emails,
// meetings and complaints, leads/deals, quotations, orders and documents.
// Each entry: at (Carbon), kind, icon, title, detail, by.
class CustomerTimeline
{
    public static function for(Contact $contact): Collection
    {
        $items = collect();
        $deals = Deal::where('contact_id', $contact->id)->get();

        Activity::where('company_id', $contact->company_id)
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('subject_type', Contact::class)->where('subject_id', $contact->id))
                ->orWhere(fn ($w) => $w->where('subject_type', Deal::class)->whereIn('subject_id', $deals->pluck('id'))))
            ->with('user')
            ->get()
            ->each(fn ($a) => $items->push([
                'at' => $a->occurred_at ?? $a->created_at,
                'kind' => $a->type,
                'icon' => ['call' => 'bi-telephone', 'email' => 'bi-envelope', 'meeting' => 'bi-people',
                    'complaint' => 'bi-exclamation-triangle', 'enquiry' => 'bi-question-circle'][$a->type] ?? 'bi-chat-left-text',
                'title' => ucfirst($a->type ?: 'note'),
                'detail' => $a->description,
                'by' => $a->user?->name,
            ]));

        foreach ($deals as $d) {
            $items->push(['at' => $d->created_at, 'kind' => 'lead', 'icon' => 'bi-bullseye',
                'title' => 'Lead opened: '.$d->title, 'detail' => $d->contact?->lead_source ? 'Source: '.$d->contact->lead_source : null, 'by' => null]);
            if ($d->closed_at) {
                $items->push(['at' => $d->closed_at, 'kind' => 'lead', 'icon' => $d->status === 'won' ? 'bi-trophy' : 'bi-x-circle',
                    'title' => ucfirst($d->status).': '.$d->title, 'detail' => $d->lost_reason, 'by' => null]);
            }
        }

        Quotation::where('contact_id', $contact->id)->get()->each(fn ($q) => $items->push([
            'at' => $q->created_at, 'kind' => 'quotation', 'icon' => 'bi-file-earmark-text',
            'title' => 'Quotation '.$q->quotation_number, 'detail' => $q->statusLabel().' · '.formatNaira($q->total_amount, 2), 'by' => null,
        ]));

        Order::where('contact_id', $contact->id)->get()->each(fn ($o) => $items->push([
            'at' => $o->created_at, 'kind' => 'order', 'icon' => 'bi-bag',
            'title' => 'Order '.$o->order_number, 'detail' => ucwords(str_replace('_', ' ', $o->status)).' · '.formatNaira($o->total_amount, 2), 'by' => null,
        ]));

        Document::where('documentable_type', Contact::class)->where('documentable_id', $contact->id)
            ->with('uploader')->get()->each(fn ($d) => $items->push([
                'at' => $d->created_at, 'kind' => 'document', 'icon' => 'bi-paperclip',
                'title' => 'Document: '.$d->original_name, 'detail' => $d->categoryLabel(), 'by' => $d->uploader?->name,
            ]));

        return $items->sortByDesc('at')->values();
    }
}
