<?php

namespace Modules\Integration\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationEventInbox extends Model
{
    protected $table = 'integration_event_inbox';

    protected $fillable = [
        'event_id',
        'source_system',
        'entity_type',
        'source_entity_id',
        'operation',
        'payload',
        'status',
        'received_at',
        'processed_at',
        'processing_error',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
