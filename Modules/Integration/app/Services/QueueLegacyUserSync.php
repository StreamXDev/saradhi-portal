<?php

namespace Modules\Integration\Services;

use App\Models\User;
use Illuminate\Support\Str;
use Modules\Integration\Models\IntegrationEventOutbox;

class QueueLegacyUserSync
{
    public function created(User $user): ?IntegrationEventOutbox
    {
        if (! config('app.new_portal.sync')) {
            return null;
        }

        $endpoint = trim((string) config('integration.legacy_user_sync_endpoint', ''));
        $secret = (string) config('integration.legacy_user_sync_secret', '');

        if ($endpoint === '' || $secret === '') {
            logger()->warning('Legacy user sync is enabled but its endpoint or shared secret is missing.', [
                'user_id' => $user->id,
            ]);
            return null;
        }

        $outbox = IntegrationEventOutbox::query()->create([
            'event_id' => (string) Str::uuid(),
            'destination' => 'saflivo.user.events',
            'entity_type' => 'user',
            'entity_id' => (string) $user->id,
            'operation' => 'created',
            'payload' => [
                'event_id' => null, // Replaced with the durable event ID below.
                'organization_code' => (string) config('integration.organization_code', 'SARADHI'),
                'source_system' => 'legacy',
                'source_user_id' => (string) $user->id,
                'operation' => 'created',
                'user' => [
                    'name' => (string) $user->name,
                    'email' => (string) $user->email,
                    'phone' => $user->phone,
                    'email_verified_at' => $user->email_verified_at?->toISOString(),
                ],
            ],
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => now(),
        ]);

        $payload = $outbox->payload;
        $payload['event_id'] = $outbox->event_id;
        $outbox->forceFill(['payload' => $payload])->save();

        return $outbox;
    }

    /**
     * Queue a profile update after the legacy profile transaction has committed.
     * Only common, non-document profile fields are shared with Saflivo.
     */
    public function profileUpdated(User $user, array $profile): ?IntegrationEventOutbox
    {
        if (! config('app.new_portal.sync')) {
            return null;
        }

        $endpoint = trim((string) config('integration.legacy_user_sync_endpoint', ''));
        $secret = (string) config('integration.legacy_user_sync_secret', '');
        if ($endpoint === '' || $secret === '') {
            logger()->warning('Legacy profile sync is enabled but its endpoint or shared secret is missing.', [
                'user_id' => $user->id,
            ]);
            return null;
        }

        $outbox = IntegrationEventOutbox::query()->create([
            'event_id' => (string) Str::uuid(),
            'destination' => 'saflivo.user.events',
            'entity_type' => 'user_profile',
            'entity_id' => (string) $user->id,
            'operation' => 'updated',
            'payload' => [
                'event_id' => null,
                'event_type' => 'profile',
                'organization_code' => (string) config('integration.organization_code', 'SARADHI'),
                'source_system' => 'legacy',
                'source_user_id' => (string) $user->id,
                'operation' => 'updated',
                'user' => [
                    'name' => (string) $user->name,
                    'phone' => $profile['phone'] ?? $user->phone,
                ],
                'profile' => $profile,
            ],
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => now(),
        ]);

        $payload = $outbox->payload;
        $payload['event_id'] = $outbox->event_id;
        $outbox->forceFill(['payload' => $payload])->save();

        return $outbox;
    }


    /** Queue a profile-photo-only event to Saflivo using the dedicated receiver. */
    public function profilePhotoUpdated(User $user): ?IntegrationEventOutbox
    {
        if (! config('app.new_portal.sync') || ! $user->avatar) {
            return null;
        }

        $endpoint = trim((string) config('integration.legacy_profile_photo_sync_endpoint', ''));
        $secret = (string) config('integration.legacy_user_sync_secret', '');
        if ($endpoint === '' || $secret === '') {
            logger()->warning('Legacy profile photo sync is enabled but its endpoint or shared secret is missing.', ['user_id' => $user->id]);
            return null;
        }

        $path = 'images/'.$user->avatar;
        if (! \Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
            logger()->warning('Legacy profile photo sync skipped because the avatar file is missing.', ['user_id' => $user->id, 'avatar' => $user->avatar]);
            return null;
        }

        $bytes = \Illuminate\Support\Facades\Storage::disk('public')->get($path);
        if (strlen($bytes) > 5 * 1024 * 1024) {
            logger()->warning('Legacy profile photo sync skipped because the avatar exceeds 5 MB.', ['user_id' => $user->id]);
            return null;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            logger()->warning('Legacy profile photo sync skipped because the avatar MIME type is unsupported.', ['user_id' => $user->id, 'mime' => $mime]);
            return null;
        }

        $eventId = (string) \Illuminate\Support\Str::uuid();
        $timestamp = $user->profile_photo_updated_at
            ? \Carbon\Carbon::parse($user->profile_photo_updated_at)->toISOString()
            : now()->toISOString();
        $outbox = IntegrationEventOutbox::query()->create([
            'event_id' => $eventId,
            'destination' => 'saflivo.profile.photos',
            'entity_type' => 'user_profile_photo',
            'entity_id' => (string) $user->id,
            'operation' => 'updated',
            'payload' => [
                'event_id' => $eventId,
                'organization_code' => (string) config('integration.organization_code', 'SARADHI'),
                'source_system' => 'legacy',
                'source_user_id' => (string) $user->id,
                'photo' => [
                    'mime_type' => $mime,
                    'filename' => basename($user->avatar),
                    'data_base64' => base64_encode($bytes),
                    'updated_at' => $timestamp,
                ],
            ],
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => now(),
        ]);

        return $outbox;
    }

}
