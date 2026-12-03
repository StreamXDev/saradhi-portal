<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_event_inbox', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->string('source_system', 50);
            $table->string('entity_type', 50);
            $table->string('source_entity_id', 64);
            $table->string('operation', 30);
            $table->json('payload');
            $table->string('status', 20)->default('received');
            $table->timestamp('received_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->text('processing_error')->nullable();
            $table->timestamps();

            $table->index(['source_system', 'entity_type', 'source_entity_id'], 'integration_inbox_entity_idx');
            $table->index(['status', 'received_at'], 'integration_inbox_status_idx');
        });

        Schema::create('integration_unit_mappings', function (Blueprint $table): void {
            $table->id();
            $table->string('source_system', 50);
            $table->string('source_unit_id', 64);
            $table->foreignId('target_unit_id')
                ->constrained('member_units')
                ->restrictOnDelete();
            $table->timestamps();

            $table->unique(
                ['source_system', 'source_unit_id'],
                'integration_unit_source_unique'
            );
            $table->unique('target_unit_id', 'integration_unit_target_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_unit_mappings');
        Schema::dropIfExists('integration_event_inbox');
    }
};
