<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_currencies', function (Blueprint $table) {
            $table->string('code', 3)->primary();
            $table->string('name', 100);
            $table->unsignedTinyInteger('precision'); // số chữ số lẻ, từ 0 đến 4
            $table->timestamps();
        });

        Schema::create('acc_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('acc_units')->noActionOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->string('doc_type', 24);
            $table->unsignedBigInteger('next_no');
            $table->unique(['unit_id', 'fiscal_year', 'doc_type'], 'acc_sequences_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_sequences');
        Schema::dropIfExists('acc_currencies');
    }
};
