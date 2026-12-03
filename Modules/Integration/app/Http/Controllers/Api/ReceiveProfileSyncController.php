<?php

namespace Modules\Integration\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Modules\Members\Models\Member;
use Modules\Members\Models\MemberDetail;
use Throwable;

class ReceiveProfileSyncController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'event_id' => ['required', 'uuid'],
            'organization_code' => ['required', 'string', 'in:'.config('integration.organization_code', 'SARADHI')],
            'entity_type' => ['required', 'in:user_profile'],
            'entity_id' => ['required', 'string', 'max:64'],
            'operation' => ['required', 'in:updated'],
            'origin_system' => ['required', 'in:saflivo'],
            'legacy_user_id' => ['required', 'integer', 'min:1'],
            'user' => ['required', 'array'],
            'user.name' => ['sometimes', 'required', 'string', 'max:255'],
            'user.phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'profile' => ['required', 'array'],
            'profile.gender' => ['sometimes', 'nullable', 'string', 'max:30'],
            'profile.date_of_birth' => ['sometimes', 'nullable', 'date'],
            'profile.blood_group' => ['sometimes', 'nullable', 'string', 'max:20'],
            'profile.whatsapp' => ['sometimes', 'nullable', 'string', 'max:50'],
            'profile.whatsapp_calling_code' => ['sometimes', 'nullable', 'string', 'max:10'],
            'profile.home_contact' => ['sometimes', 'nullable', 'string', 'max:50'],
            'profile.profession' => ['sometimes', 'nullable', 'string', 'max:255'],
            'profile.company' => ['sometimes', 'nullable', 'string', 'max:255'],
            'profile.company_address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'profile_photo' => ['sometimes', 'nullable', 'array'],
            'profile_photo.mime_type' => ['required_with:profile_photo', 'in:image/jpeg,image/png,image/webp'],
            'profile_photo.filename' => ['nullable', 'string', 'max:255'],
            'profile_photo.data_base64' => ['required_with:profile_photo', 'string', 'max:7000000'],
            'profile_photo.updated_at' => ['required_with:profile_photo', 'date'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $event = $validator->validated();

        if ((string) $event['entity_id'] === '') {
            return response()->json(['success' => false, 'message' => 'Invalid entity ID.'], 422);
        }

        try {
            $result = DB::transaction(function () use ($event): array {
                $inserted = DB::table('integration_event_inbox')->insertOrIgnore([
                    'event_id' => $event['event_id'],
                    'source_system' => 'saflivo',
                    'entity_type' => 'user_profile',
                    'source_entity_id' => (string) $event['entity_id'],
                    'operation' => 'updated',
                    'payload' => json_encode($event, JSON_THROW_ON_ERROR),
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

                $user = User::query()->lockForUpdate()->findOrFail((int) $event['legacy_user_id']);
                $userValues = [];
                if (array_key_exists('name', $event['user'])) {
                    $userValues['name'] = $event['user']['name'];
                }
                if (array_key_exists('phone', $event['user'])) {
                    $userValues['phone'] = $event['user']['phone'];
                }
                if ($userValues !== []) {
                    $user->forceFill($userValues)->save();
                }

                $member = Member::query()->where('user_id', $user->id)->lockForUpdate()->first();
                if ($member) {
                    $memberValues = [];
                    foreach (['gender', 'blood_group'] as $field) {
                        if (array_key_exists($field, $event['profile'])) {
                            $memberValues[$field] = $event['profile'][$field];
                        }
                    }
                    if ($memberValues !== []) {
                        $member->forceFill($memberValues)->save();
                    }
                }

                $details = MemberDetail::query()->where('user_id', $user->id)->lockForUpdate()->first();
                if ($details) {
                    $profile = $event['profile'];
                    $detailValues = [];
                    $map = [
                        'date_of_birth' => 'dob',
                        'whatsapp' => 'whatsapp',
                        'home_contact' => 'emergency_phone',
                        'profession' => 'profession',
                        'company' => 'company',
                        'company_address' => 'company_address',
                    ];

                    foreach ($map as $source => $target) {
                        if (array_key_exists($source, $profile)) {
                            // Legacy member_details.dob is NOT NULL. Do not
                            // attempt to clear it when Saflivo sends null.
                            if ($source === 'date_of_birth' && $profile[$source] === null) {
                                continue;
                            }
                            $detailValues[$target] = $profile[$source];
                        }
                    }

                    if (array_key_exists('whatsapp_calling_code', $profile)) {
                        $detailValues['whatsapp_code'] = $profile['whatsapp_calling_code'] === null
                            ? null
                            : ltrim((string) $profile['whatsapp_calling_code'], '+');
                    }

                    if ($detailValues !== []) {
                        $details->forceFill($detailValues)->save();
                    }
                }

                if (! empty($event['profile_photo'])) {
                    $photo = $event['profile_photo'];
                    $bytes = base64_decode($photo['data_base64'], true);
                    if ($bytes === false || strlen($bytes) > 5 * 1024 * 1024) {
                        throw new \RuntimeException('The synchronized profile photo is invalid or exceeds 5 MB.');
                    }
                    $finfo = new \finfo(FILEINFO_MIME_TYPE);
                    $actualMime = $finfo->buffer($bytes);
                    if ($actualMime !== $photo['mime_type'] || ! in_array($actualMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                        throw new \RuntimeException('The synchronized profile photo MIME type is invalid.');
                    }
                    $incomingAt = Carbon::parse($photo['updated_at']);
                    $currentAt = $user->profile_photo_updated_at ? Carbon::parse($user->profile_photo_updated_at) : null;
                    if ($currentAt === null || $incomingAt->greaterThan($currentAt)) {
                        $extension = match ($actualMime) {
                            'image/jpeg' => 'jpg',
                            'image/png' => 'png',
                            'image/webp' => 'webp',
                        };
                        $newName = 'sync_'.$user->id.'_'.Str::uuid().'.'.$extension;
                        Storage::disk('public')->put('images/'.$newName, $bytes);
                        $oldAvatar = $user->avatar;
                        $user->forceFill([
                            'avatar' => $newName,
                            'profile_photo_updated_at' => $incomingAt,
                        ])->save();
                        if ($oldAvatar && $oldAvatar !== $newName) {
                            Storage::disk('public')->delete('images/'.$oldAvatar);
                        }
                    }
                }

                DB::table('integration_event_inbox')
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
                    'legacy_user_id' => $user->id,
                ];
            }, 3);

            return response()->json($result);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'The profile synchronization event could not be processed.',
            ], 500);
        }
    }
}
