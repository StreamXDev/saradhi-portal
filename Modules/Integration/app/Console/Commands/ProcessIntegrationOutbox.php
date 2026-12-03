<?php

namespace Modules\Integration\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Integration\Models\IntegrationEventOutbox;
use Throwable;

class ProcessIntegrationOutbox extends Command
{
    protected $signature = 'integration:process-outbox {--limit=100}';

    protected $description = 'Deliver pending integration events to configured remote systems.';

    public function handle(): int
    {
        $userEndpoint = trim((string) config('integration.legacy_user_sync_endpoint', ''));
        $photoEndpoint = trim((string) config('integration.legacy_profile_photo_sync_endpoint', ''));
        $secret = (string) config('integration.legacy_user_sync_secret', '');
        $key = (string) config('integration.legacy_user_sync_key', 'saradhi');

        if ($secret === '') {
            $this->error('Legacy user sync shared secret is not configured.');
            return self::FAILURE;
        }

        IntegrationEventOutbox::query()
            ->where('status', 'processing')
            ->where('locked_at', '<', now()->subMinutes(10))
            ->update([
                'status' => 'pending',
                'locked_at' => null,
                'available_at' => now(),
                'updated_at' => now(),
            ]);

        $limit = max(1, min(1000, (int) $this->option('limit')));
        $sent = 0;
        $failed = 0;

        $ids = IntegrationEventOutbox::query()
            ->whereIn('destination', ['saflivo.user.events', 'saflivo.profile.photos'])
            ->where('status', 'pending')
            ->where(function ($query): void {
                $query->whereNull('available_at')->orWhere('available_at', '<=', now());
            })
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        foreach ($ids as $id) {
            $event = DB::transaction(function () use ($id): ?IntegrationEventOutbox {
                $locked = IntegrationEventOutbox::query()->whereKey($id)->lockForUpdate()->first();
                if (! $locked || $locked->status !== 'pending') {
                    return null;
                }

                $locked->forceFill(['status' => 'processing', 'locked_at' => now()])->save();
                return $locked;
            });

            if (! $event) {
                continue;
            }
            $endpoint = $event->destination === 'saflivo.profile.photos' ? $photoEndpoint : $userEndpoint;
            $scheme = strtolower((string) parse_url($endpoint, PHP_URL_SCHEME));
            $host = strtolower((string) parse_url($endpoint, PHP_URL_HOST));
            $validUrl = filter_var($endpoint, FILTER_VALIDATE_URL) !== false;
            $localHttpAllowed = $scheme === 'http'
                && (bool) config('integration.legacy_user_sync_allow_http_local', false)
                && in_array($host, ['localhost', '127.0.0.1', '::1'], true);

            if ($endpoint === '' || ! $validUrl || ($scheme !== 'https' && ! $localHttpAllowed)) {
                $error = $endpoint === ''
                    ? 'The endpoint for '.$event->destination.' is not configured.'
                    : 'The configured sync endpoint must use HTTPS (except explicitly allowed localhost testing).';
            } else {
                try {
                    $body = json_encode($event->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    $timestamp = (string) now()->timestamp;
                    $signature = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

                    $response = Http::timeout(30)
                        ->withHeaders([
                            'Accept' => 'application/json',
                            'Content-Type' => 'application/json',
                            'X-Integration-Key' => $key,
                            'X-Integration-Timestamp' => $timestamp,
                            'X-Integration-Signature' => $signature,
                        ])
                        ->withBody($body, 'application/json')
                        ->post($endpoint);

                    if ($response->successful()) {
                        $event->forceFill([
                            'status' => 'sent',
                            'sent_at' => now(),
                            'locked_at' => null,
                            'last_error' => null,
                            'attempts' => $event->attempts + 1,
                        ])->save();
                        $sent++;
                        continue;
                    }

                    $error = 'HTTP '.$response->status().': '.substr((string) $response->body(), 0, 2000);
                } catch (Throwable $exception) {
                    $error = $exception->getMessage();
                }
            }

            $attempts = $event->attempts + 1;
            $event->forceFill([
                'status' => $attempts >= 12 ? 'failed' : 'pending',
                'attempts' => $attempts,
                'available_at' => $attempts >= 12
                    ? null
                    : now()->addSeconds(min(21600, 30 * (2 ** min($attempts, 10)))),
                'locked_at' => null,
                'last_error' => $error,
            ])->save();
            $failed++;
        }

        $this->info("Delivered: {$sent}; scheduled for retry: {$failed}.");
        return self::SUCCESS;
    }
}
