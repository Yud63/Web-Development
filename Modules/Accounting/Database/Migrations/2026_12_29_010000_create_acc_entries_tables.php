<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ACC-CHG-01: bút toán, dòng bút toán, lần ghi sổ, quan hệ đảo. Xem docs/design/ERD.md mục 2. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('unit_id')->constrained('acc_units')->noActionOnDelete();
            $table->foreignId('period_id')->constrained('acc_periods')->noActionOnDelete();
            $table->date('entry_date');
            $table->string('type', 24);
            $table->string('description', 500);
            $table->string('document_ref', 100);
            $table->date('document_date');
            $table->string('currency', 3);
            $table->decimal('fx_rate', 20, 8)->default(1);
            $table->string('status', 24);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->constrained('users')->noActionOnDelete();
            $table->string('idempotency_key', 64);
            $table->string('request_hash', 64);
            // Chỉ có ở bút toán đảo: trỏ về bút toán gốc.
            $table->foreignUuid('reverses_entry_id')->nullable()->constrained('acc_entries')->noActionOnDelete();
            $table->timestamps();
            $table->unique(['unit_id', 'created_by', 'idempotency_key'], 'acc_entries_idempotency_unique');
            $table->index(['unit_id', 'status', 'entry_date'], 'acc_entries_unit_status_date_index');
        });

        Schema::create('acc_entry_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('entry_id')->constrained('acc_entries')->noActionOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->foreignId('account_id')->constrained('acc_accounts')->noActionOnDelete();
            $table->string('partner_type', 24)->nullable();
            $table->string('partner_ref', 64)->nullable();
            $table->string('partner_name', 200)->nullable();
            $table->string('description', 500)->nullable();
            foreach (['debit', 'credit', 'debit_base', 'credit_base'] as $column) {
                $table->decimal($column, 20, 4)->default(0);
            }
            $table->timestamps();
            $table->unique(['entry_id', 'line_no'], 'acc_entry_lines_entry_line_unique');
        });

        // Có một dòng ở đây nghĩa là bút toán đã ghi sổ.
        Schema::create('acc_postings', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('entry_id')->constrained('acc_entries')->noActionOnDelete();
            $table->foreignId('unit_id')->constrained('acc_units')->noActionOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->unsignedInteger('entry_no');
            $table->foreignId('posted_by')->constrained('users')->noActionOnDelete();
            $table->timestamp('posted_at');
            $table->unique('entry_id', 'acc_postings_entry_unique');
            $table->unique(['unit_id', 'fiscal_year', 'entry_no'], 'acc_postings_unit_year_no_unique');
        });

        Schema::create('acc_reversals', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('original_entry_id')->constrained('acc_entries')->noActionOnDelete();
            $table->foreignUuid('reversal_entry_id')->constrained('acc_entries')->noActionOnDelete();
            $table->string('reason', 500);
            $table->timestamp('created_at');
            $table->unique('original_entry_id', 'acc_reversals_original_unique');
            $table->unique('reversal_entry_id', 'acc_reversals_reversal_unique');
        });

        // Hạn mức duyệt của từng người tại đơn vị. Để trống là không giới hạn.
        Schema::table('acc_unit_members', function (Blueprint $table) {
            $table->decimal('approval_limit', 20, 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('acc_unit_members', fn (Blueprint $table) => $table->dropColumn('approval_limit'));
        foreach (['acc_reversals', 'acc_postings', 'acc_entry_lines', 'acc_entries'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
