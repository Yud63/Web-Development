<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ACC-CHG-02, ACC-CHG-03: công nợ từ hóa đơn và chi trả nhà cung cấp. Xem docs/design/ERD.md mục 3. */
return new class extends Migration
{
    public function up(): void
    {
        // Loại hóa đơn nào thì hạch toán vào tài khoản nào.
        Schema::create('acc_account_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('acc_units')->noActionOnDelete();
            $table->string('document_type', 24);
            $table->string('line_kind', 24);
            $table->foreignId('account_id')->constrained('acc_accounts')->noActionOnDelete();
            $table->timestamps();
            $table->unique(['unit_id', 'document_type', 'line_kind'], 'acc_account_mappings_unique');
        });

        // Mỗi phiên bản của một hóa đơn chỉ có một dòng, dù Invoicing gửi lại bao nhiêu lần.
        Schema::create('acc_posting_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('unit_id')->constrained('acc_units')->noActionOnDelete();
            $table->string('source_module', 40);
            $table->string('source_type', 24);
            $table->string('source_id', 64);
            $table->unsignedInteger('source_version');
            $table->string('event_id', 64);
            $table->json('payload');
            $table->string('payload_hash', 64);
            $table->string('status', 24);
            $table->string('error_code', 40)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->foreignUuid('entry_id')->nullable()->constrained('acc_entries')->noActionOnDelete();
            $table->timestamps();
            $table->unique(['source_module', 'source_type', 'source_id', 'source_version'], 'acc_posting_requests_source_unique');
            $table->unique('event_id', 'acc_posting_requests_event_unique');
            $table->index(['unit_id', 'status'], 'acc_posting_requests_unit_status_index');
        });

        // Khoản nợ. Luôn giữ 0 <= reserved_amount <= open_amount <= original_amount.
        Schema::create('acc_open_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('unit_id')->constrained('acc_units')->noActionOnDelete();
            $table->foreignUuid('posting_request_id')->constrained('acc_posting_requests')->noActionOnDelete();
            $table->foreignId('account_id')->constrained('acc_accounts')->noActionOnDelete();
            $table->string('direction', 24);
            $table->string('partner_ref', 64);
            $table->string('partner_name', 200);
            $table->string('document_ref', 100);
            $table->date('document_date');
            $table->date('due_date')->nullable();
            $table->string('currency', 3);
            foreach (['original_amount', 'open_amount', 'reserved_amount'] as $column) {
                $table->decimal($column, 20, 4);
            }
            $table->string('status', 24);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique('posting_request_id', 'acc_open_items_request_unique');
            $table->index(['unit_id', 'direction', 'partner_ref'], 'acc_open_items_partner_index');
        });

        Schema::create('acc_payment_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('unit_id')->constrained('acc_units')->noActionOnDelete();
            $table->string('partner_ref', 64);
            $table->string('partner_name', 200);
            $table->string('beneficiary_name', 200);
            $table->string('beneficiary_bank', 200);
            $table->string('beneficiary_account', 64);
            $table->string('currency', 3);
            $table->decimal('amount', 20, 4);
            $table->foreignId('pay_account_id')->constrained('acc_accounts')->noActionOnDelete();
            $table->string('document_ref', 100);
            $table->date('document_date');
            $table->string('description', 500);
            $table->string('status', 24);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->constrained('users')->noActionOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->noActionOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('idempotency_key', 64);
            $table->string('request_hash', 64);
            $table->timestamps();
            $table->unique(['unit_id', 'created_by', 'idempotency_key'], 'acc_payment_requests_idempotency_unique');
            $table->index(['unit_id', 'status'], 'acc_payment_requests_unit_status_index');
        });

        Schema::create('acc_payment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('payment_request_id')->constrained('acc_payment_requests')->noActionOnDelete();
            $table->foreignUuid('open_item_id')->constrained('acc_open_items')->noActionOnDelete();
            $table->decimal('amount', 20, 4);
            $table->timestamps();
            $table->unique(['payment_request_id', 'open_item_id'], 'acc_payment_items_unique');
        });

        // Bằng chứng ngân hàng đã chuyển tiền. Một mã giao dịch chỉ dùng một lần cho mỗi tài khoản chi.
        Schema::create('acc_payment_proofs', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('payment_request_id')->constrained('acc_payment_requests')->noActionOnDelete();
            $table->foreignId('pay_account_id')->constrained('acc_accounts')->noActionOnDelete();
            $table->string('bank_reference', 100);
            $table->date('paid_date');
            $table->decimal('amount', 20, 4);
            $table->foreignUuid('entry_id')->constrained('acc_entries')->noActionOnDelete();
            $table->foreignId('confirmed_by')->constrained('users')->noActionOnDelete();
            $table->timestamp('created_at');
            $table->unique('payment_request_id', 'acc_payment_proofs_payment_unique');
            $table->unique(['pay_account_id', 'bank_reference'], 'acc_payment_proofs_reference_unique');
            $table->unique('entry_id', 'acc_payment_proofs_entry_unique');
        });
    }

    public function down(): void
    {
        foreach (['acc_payment_proofs', 'acc_payment_items', 'acc_payment_requests', 'acc_open_items',
            'acc_posting_requests', 'acc_account_mappings'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
