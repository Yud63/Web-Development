<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique('acc_units_code_unique');
            $table->string('name', 150);
            $table->string('base_currency', 3);
            $table->string('timezone', 64);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('acc_unit_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('acc_units')->noActionOnDelete();
            $table->foreignId('user_id')->constrained('users')->noActionOnDelete();
            $table->string('role', 24);
            $table->timestamps();
            $table->unique(['unit_id', 'user_id', 'role'], 'acc_unit_members_unique');
            $table->index('user_id', 'acc_unit_members_user_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_unit_members');
        Schema::dropIfExists('acc_units');
    }
};