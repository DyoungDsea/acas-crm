<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// One place that builds ORDER / RECEIPT numbers.
//
// Why it exists: the number prefix is the first 3 letters of the
// company name, so every company starting "ACA" (ACAS Pharmacy, ACAS
// Hotel, ...) gets the same prefix. The old per-company COUNT()+1
// then produced the same number in two companies, and because
// orders.order_number / receipts.receipt_number are UNIQUE across the
// whole table, the second insert threw. Here the next number is read
// from the highest number already issued with that prefix+year, across
// all companies, so the counter is shared and can never collide.
class DocumentNumber
{
    public static function order(string $companyName): string
    {
        return self::next('orders', 'order_number', $companyName);
    }

    public static function quotation(string $companyName): string
    {
        return self::next('quotations', 'quotation_number', $companyName, 'QT');
    }

    public static function serviceJob(string $companyName): string
    {
        return self::next('service_jobs', 'job_number', $companyName, 'SJ');
    }

    public static function purchaseOrder(string $companyName): string
    {
        return self::next('purchase_orders', 'po_number', $companyName, 'PO');
    }

    public static function sourcingRequest(string $companyName): string
    {
        return self::next('sourcing_requests', 'request_number', $companyName, 'SR');
    }

    public static function shipment(string $companyName): string
    {
        return self::next('shipments', 'reference', $companyName, 'SH');
    }

    public static function trip(string $companyName): string
    {
        return self::next('logistics_trips', 'trip_number', $companyName, 'TR');
    }

    public static function processingRun(string $companyName): string
    {
        return self::next('processing_runs', 'run_number', $companyName, 'PR');
    }

    public static function creditNote(string $companyName): string
    {
        return self::next('credit_notes', 'credit_number', $companyName, 'CN');
    }

    public static function receipt(string $companyName): string
    {
        return self::next('receipts', 'receipt_number', $companyName);
    }

    private static function next(string $table, string $column, string $companyName, string $tag = ''): string
    {
        $prefix = strtoupper(Str::substr(Str::slug($companyName), 0, 3)).($tag ? "-{$tag}" : '');
        $year = now()->year;
        $stem = "{$prefix}-{$year}-";

        $max = DB::table($table)->where($column, 'like', $stem.'%')->max($column);
        $last = $max ? (int) substr($max, -6) : 0;

        return $stem.str_pad((string) ($last + 1), 6, '0', STR_PAD_LEFT);
    }
}
