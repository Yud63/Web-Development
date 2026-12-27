<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('acc_units')->noActionOnDelete();
            $table->string('code', 20);
            $table->string('name', 200);
            $table->string('type', 24);
            $table->string('normal_side', 24);
            $table->foreignId('parent_id')->nullable()->constrained('acc_accounts')->noActionOnDelete();
            $table->boolean('is_postable');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['unit_id', 'code'], 'acc_accounts_unit_code_unique');
        });

        Schema::create('acc_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('acc_units')->noActionOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->unsignedTinyInteger('period_no');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 24);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['unit_id', 'fiscal_year', 'period_no'], 'acc_periods_unit_year_no_unique');
            $table->index(['unit_id', 'start_date', 'end_date'], 'acc_periods_unit_dates_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_periods');
        Schema::dropIfExists('acc_accounts');
    }
};
