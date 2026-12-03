<?php

namespace Modules\Integration\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Members\Models\MemberUnit;

class IntegrationUnitMapping extends Model
{
    protected $table = 'integration_unit_mappings';

    protected $fillable = [
        'source_system',
        'source_unit_id',
        'target_unit_id',
    ];

    public function targetUnit(): BelongsTo
    {
        return $this->belongsTo(MemberUnit::class, 'target_unit_id');
    }
}
