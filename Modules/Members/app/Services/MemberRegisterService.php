<?php

namespace Modules\Members\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class MemberRegisterService
{
    /**
     * Synchronize a legacy login identity to Saflivo.
     * Membership itself is intentionally not created here: Saflivo owns
     * application review, approval, payment and final membership activation.
     */
    public function transferCreateUser(Request $data): ?array
    {
        if (! config('app.new_portal.sync')) {
            return null;
        }

        $email = trim((string) $data->input('email'));
        $user = $email !== '' ? User::query()->where('email', $email)->first() : null;

        if (! $user) {
            Log::warning('Legacy user sync was not queued because the local user could not be resolved.', [
                'email' => $email,
            ]);
            return null;
        }

        try {
            $outbox = app(\Modules\Integration\Services\QueueLegacyUserSync::class)->created($user);

            return $outbox ? [
                'success' => true,
                'event_id' => $outbox->event_id,
                'status' => 'queued',
            ] : null;
        } catch (Throwable $exception) {
            Log::error('Legacy user sync event could not be queued.', [
                'user_id' => $user->id,
                'exception' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Legacy membership push is intentionally disabled. Saflivo is the system
     * of record for membership applications and membership lifecycle changes.
     * This method remains temporarily for old call sites until the dedicated
     * application-event bridge replaces them.
     */
    public function transferCreateMember(array $data): ?array
    {
        Log::notice('Legacy membership push was not sent; membership workflow is owned by Saflivo.', [
            'provided_keys' => array_keys($data),
        ]);

        return null;
    }
}
