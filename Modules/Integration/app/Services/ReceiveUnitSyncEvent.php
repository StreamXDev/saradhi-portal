<?php

namespace Modules\Integration\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Integration\Models\IntegrationEventInbox;
use Modules\Integration\Models\IntegrationUnitMapping;
use Modules\Members\Models\MemberUnit;

class ReceiveUnitSyncEvent
{
    /**
     * The caller must validate the request envelope before calling this service.
     *
     * The inbox insert and unit mutation are committed atomically. If processing
     * fails, the inbox insert rolls back so Saflivo can safely retry the event.
     */
    public function handle(array $event): array
    {
        return DB::transaction(function () use ($event): array {
            $inserted = DB::table('integration_event_inbox')->insertOrIgnore([
                'event_id' => $event['event_id'],
                'source_system' => $event['origin_system'],
                'entity_type' => $event['entity_type'],
                'source_entity_id' => (string) $event['entity_id'],
                'operation' => $event['operation'],
                'payload' => json_encode($event['payload'], JSON_THROW_ON_ERROR),
                'status' => 'processing',
                'received_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                return [
                    'success' => true,
                    'event_id' => $event['event_id'],
                    'status' => 'duplicate',
                ];
            }

            $unit = $this->resolveUnit($event);

            $payload = $event['payload'];

            if ($event['operation'] === 'created' && $unit === null) {
                $unit = MemberUnit::query()->create([
                    'slug' => $payload['code'],
                    'name' => $payload['name'],
                    'active' => $payload['is_active'],
                ]);
            } elseif ($unit !== null) {
                $unit->forceFill([
                    'name' => $payload['name'],
                    'active' => $payload['is_active'],
                ])->save();
            } else {
                throw ValidationException::withMessages([
                    'entity_id' => [
                        'The unit does not exist in Saradhi. A create event must be received first.',
                    ],
                ]);
            }

            IntegrationUnitMapping::query()->updateOrCreate(
                [
                    'source_system' => $event['origin_system'],
                    'source_unit_id' => (string) $event['entity_id'],
                ],
                [
                    'target_unit_id' => $unit->id,
                ],
            );

            IntegrationEventInbox::query()
                ->where('event_id', $event['event_id'])
                ->update([
                    'status' => 'processed',
                    'processed_at' => now(),
                    'updated_at' => now(),
                ]);

            return [
                'success' => true,
                'event_id' => $event['event_id'],
                'status' => 'processed',
                'unit_id' => $unit->id,
            ];
        }, 3);
    }

    private function resolveUnit(array $event): ?MemberUnit
    {
        $mapping = IntegrationUnitMapping::query()
            ->where('source_system', $event['origin_system'])
            ->where('source_unit_id', (string) $event['entity_id'])
            ->lockForUpdate()
            ->first();

        if ($mapping) {
            return MemberUnit::query()->lockForUpdate()->find($mapping->target_unit_id);
        }

        // Imported legacy units retain their original slug/code. This allows
        // the first Saflivo event to bind to the existing Saradhi unit.
        return MemberUnit::query()
            ->where('slug', $event['payload']['code'])
            ->lockForUpdate()
            ->first();
    }
}
