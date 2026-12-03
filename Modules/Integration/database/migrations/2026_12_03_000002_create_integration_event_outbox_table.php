<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_event_outbox', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->string('destination', 100);
            $table->string('entity_type', 50);
            $table->string('entity_id', 64);
            $table->string('operation', 30);
            $table->json('payload');
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['status', 'available_at'], 'integration_outbox_ready_idx');
            $table->index(['entity_type', 'entity_id'], 'integration_outbox_entity_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_event_outbox');
    }
};
