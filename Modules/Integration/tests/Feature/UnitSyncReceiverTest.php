<?php

namespace Modules\Integration\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Integration\Models\IntegrationEventInbox;
use Modules\Members\Models\MemberUnit;
use Tests\TestCase;

class UnitSyncReceiverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'integration.integration_key' => 'saflivo',
            'integration.shared_secret' => 'test-shared-secret',
            'integration.organization_code' => 'SARADHI',
            'integration.timestamp_tolerance_seconds' => 300,
        ]);
    }

    public function test_valid_signed_create_event_creates_unit_and_mapping(): void
    {
        $event = $this->eventPayload('created');

        $response = $this->postSignedEvent($event);

        $response->assertOk()
            ->assertJsonPath('status', 'processed');

        $unit = MemberUnit::query()->where('slug', 'sync-test-unit')->first();

        $this->assertNotNull($unit);
        $this->assertSame('Sync Test Unit', $unit->name);
        $this->assertTrue((bool) $unit->active);

        $this->assertDatabaseHas('integration_unit_mappings', [
            'source_system' => 'saflivo',
            'source_unit_id' => $event['entity_id'],
            'target_unit_id' => $unit->id,
        ]);

        $this->assertDatabaseHas('integration_event_inbox', [
            'event_id' => $event['event_id'],
            'status' => 'processed',
        ]);
    }

    public function test_duplicate_event_is_acknowledged_without_creating_another_unit(): void
    {
        $event = $this->eventPayload('created');

        $this->postSignedEvent($event)->assertOk();
        $this->postSignedEvent($event)
            ->assertOk()
            ->assertJsonPath('status', 'duplicate');

        $this->assertSame(1, MemberUnit::query()->where('slug', 'sync-test-unit')->count());
        $this->assertSame(1, IntegrationEventInbox::query()->where('event_id', $event['event_id'])->count());
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $event = $this->eventPayload('created');
        $timestamp = (string) now()->timestamp;
        $body = json_encode($event, JSON_UNESCAPED_SLASHES);

        $response = $this->call(
            'POST',
            '/api/integration/v1/units/events',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_INTEGRATION_KEY' => 'saflivo',
                'HTTP_X_INTEGRATION_TIMESTAMP' => $timestamp,
                'HTTP_X_INTEGRATION_SIGNATURE' => 'invalid-signature',
            ],
            $body
        );

        $response->assertUnauthorized();
        $this->assertDatabaseCount('integration_event_inbox', 0);
    }

    public function test_stale_timestamp_is_rejected(): void
    {
        $event = $this->eventPayload('created');
        $timestamp = (string) now()->subMinutes(10)->timestamp;
        $body = json_encode($event, JSON_UNESCAPED_SLASHES);
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'test-shared-secret');

        $response = $this->call(
            'POST',
            '/api/integration/v1/units/events',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_INTEGRATION_KEY' => 'saflivo',
                'HTTP_X_INTEGRATION_TIMESTAMP' => $timestamp,
                'HTTP_X_INTEGRATION_SIGNATURE' => $signature,
            ],
            $body
        );

        $response->assertUnauthorized();
    }

    public function test_non_null_parent_id_is_rejected(): void
    {
        $event = $this->eventPayload('created');
        $event['payload']['parent_id'] = '10';

        $this->postSignedEvent($event)
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('member_units', 0);
    }

    public function test_existing_unit_is_updated_by_code_and_mapping_is_created(): void
    {
        $unit = MemberUnit::query()->create([
            'slug' => 'sync-test-unit',
            'name' => 'Old Name',
            'active' => true,
        ]);

        $event = $this->eventPayload('updated');

        $this->postSignedEvent($event)->assertOk();

        $this->assertDatabaseHas('member_units', [
            'id' => $unit->id,
            'slug' => 'sync-test-unit',
            'name' => 'Sync Test Unit',
            'active' => 0,
        ]);

        $this->assertDatabaseHas('integration_unit_mappings', [
            'source_system' => 'saflivo',
            'source_unit_id' => $event['entity_id'],
            'target_unit_id' => $unit->id,
        ]);
    }

    private function eventPayload(string $operation): array
    {
        $id = (string) random_int(1000, 999999);

        return [
            'event_id' => (string) Str::uuid(),
            'organization_code' => 'SARADHI',
            'entity_type' => 'unit',
            'entity_id' => $id,
            'operation' => $operation,
            'origin_system' => 'saflivo',
            'payload' => [
                'id' => $id,
                'name' => 'Sync Test Unit',
                'code' => 'sync-test-unit',
                'parent_id' => null,
                'is_active' => $operation !== 'updated',
                'updated_at' => now()->toISOString(),
            ],
        ];
    }

    private function postSignedEvent(array $event)
    {
        $body = json_encode($event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = (string) now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'test-shared-secret');

        return $this->call(
            'POST',
            '/api/integration/v1/units/events',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_INTEGRATION_KEY' => 'saflivo',
                'HTTP_X_INTEGRATION_TIMESTAMP' => $timestamp,
                'HTTP_X_INTEGRATION_SIGNATURE' => $signature,
            ],
            $body
        );
    }
}
