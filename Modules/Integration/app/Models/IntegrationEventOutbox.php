<?php

namespace Modules\Integration\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationEventOutbox extends Model
{
    protected $table = 'integration_event_outbox';

    protected $fillable = [
        'event_id', 'destination', 'entity_type', 'entity_id', 'operation',
        'payload', 'status', 'attempts', 'available_at', 'locked_at',
        'sent_at', 'last_error',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'available_at' => 'datetime',
            'locked_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }
}
