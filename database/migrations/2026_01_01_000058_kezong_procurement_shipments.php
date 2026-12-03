<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Kezong Trading (company type "trading"): sourcing requests with supplier
// quotes, purchase orders in a foreign currency with landed costs, supplier
// payments, shipments with a document checklist, and exchange rates.
// Customer orders stay in naira; foreign currency is for the supplier side.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->string('currency', 3);                    // USD, CNY, EUR, GBP
            $table->decimal('rate_to_ngn', 16, 6);            // 1 unit of currency = this many naira
            $table->date('effective_on');
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'currency', 'effective_on']);
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->string('po_number', 40)->unique();
            $table->foreignUlid('supplier_contact_id')->constrained('contacts');
            $table->string('currency', 3)->default('NGN');
            $table->decimal('exchange_rate', 16, 6)->default(1);   // naira per 1 unit of currency
            $table->string('status', 20)->default('ordered');      // draft, ordered, partially_received, received, cancelled
            $table->date('ordered_on')->nullable();
            $table->date('expected_on')->nullable();
            $table->string('origin_country', 80)->nullable();
            $table->string('reference', 120)->nullable();          // supplier proforma / invoice number
            $table->text('notes')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignUlid('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_price', 14, 2);                  // in the PO currency
            $table->decimal('received_qty', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('purchase_costs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->string('cost_type', 20);                       // freight, customs_duty, clearing_fee, insurance, handling, other
            $table->foreignUlid('party_contact_id')->nullable()->constrained('contacts')->nullOnDelete(); // agent / forwarder
            $table->decimal('amount_ngn', 14, 2);
            $table->date('incurred_on')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->decimal('amount', 14, 2);                      // in the PO currency
            $table->decimal('exchange_rate', 16, 6)->default(1);   // rate on the day it was paid
            $table->decimal('amount_ngn', 14, 2);
            $table->string('method', 20)->default('transfer');
            $table->string('reference')->nullable();
            $table->date('paid_on');
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sourcing_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->string('request_number', 40)->unique();
            $table->foreignUlid('customer_contact_id')->constrained('contacts');
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignUlid('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->decimal('quantity', 12, 2)->default(1);
            $table->string('unit', 30)->nullable();
            $table->decimal('target_price_ngn', 14, 2)->nullable();
            $table->date('needed_by')->nullable();
            $table->string('status', 20)->default('open');        // open, quoted, ordered, closed, cancelled
            $table->ulid('chosen_quote_id')->nullable();
            // how Kezong earns on it: none | fixed | percent_of_goods | markup_on_cost
            $table->string('fee_type', 20)->default('none');
            $table->decimal('fee_value', 12, 4)->default(0);
            $table->foreignUlid('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignUlid('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->foreignUlid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });

        Schema::create('sourcing_quotes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('sourcing_request_id')->constrained('sourcing_requests')->cascadeOnDelete();
            $table->foreignUlid('supplier_contact_id')->constrained('contacts');
            $table->string('currency', 3)->default('NGN');
            $table->decimal('unit_price', 14, 2);                  // in that currency
            $table->decimal('exchange_rate', 16, 6)->default(1);
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->string('origin_country', 80)->nullable();
            $table->date('valid_until')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('shipments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 60);
            $table->foreignUlid('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->foreignUlid('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignUlid('supplier_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignUlid('agent_contact_id')->nullable()->constrained('contacts')->nullOnDelete(); // forwarder / clearing agent
            $table->string('direction', 10)->default('import');    // import, export
            $table->string('origin_country', 80)->nullable();
            $table->string('destination', 120)->nullable();
            $table->string('status', 20)->default('ordered');      // sourcing, ordered, in_transit, at_customs, cleared, delivered
            $table->date('eta')->nullable();
            $table->date('arrived_on')->nullable();
            $table->string('bl_number', 80)->nullable();           // bill of lading / airway bill
            $table->string('container_no', 80)->nullable();
            $table->string('customs_status')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });

        Schema::create('shipment_documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->string('doc_type', 30);
            $table->string('file_path');
            $table->string('original_name');
            $table->foreignUlid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_documents');
        Schema::dropIfExists('shipments');
        Schema::dropIfExists('sourcing_quotes');
        Schema::dropIfExists('sourcing_requests');
        Schema::dropIfExists('purchase_payments');
        Schema::dropIfExists('purchase_costs');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('exchange_rates');
    }
};
