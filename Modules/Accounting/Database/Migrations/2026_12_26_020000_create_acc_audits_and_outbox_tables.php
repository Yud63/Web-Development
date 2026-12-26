<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('acc_units')->noActionOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->string('subject_type', 120);
            $table->string('subject_id', 36);
            $table->string('event', 64);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('created_at');

            $table->index(['subject_type', 'subject_id'], 'acc_audits_subject_index');
            $table->index(['unit_id', 'created_at'], 'acc_audits_unit_created_index');
        });

        Schema::create('acc_outbox', function (Blueprint $table): void {
            $table->id();
            $table->string('event_id', 36)->unique('acc_outbox_event_id_unique');
            $table->string('topic', 100);
            $table->json('payload');
            $table->string('status', 24);
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'available_at'], 'acc_outbox_status_avail_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_outbox');
        Schema::dropIfExists('acc_audits');
    }
};
