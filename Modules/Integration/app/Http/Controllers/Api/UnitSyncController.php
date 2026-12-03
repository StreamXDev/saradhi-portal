<?php

namespace Modules\Integration\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Integration\Services\ReceiveUnitSyncEvent;
use Throwable;

class UnitSyncController extends Controller
{
    public function __invoke(
        Request $request,
        ReceiveUnitSyncEvent $receiver,
    ): JsonResponse {
        $validator = Validator::make($request->all(), [
            'event_id' => ['required', 'uuid'],
            'organization_code' => [
                'required',
                'string',
                'in:'.config('integration.organization_code', 'SARADHI'),
            ],
            'entity_type' => ['required', 'in:unit'],
            'entity_id' => ['required', 'string', 'max:64'],
            'operation' => ['required', 'in:created,updated,activated,deactivated'],
            'origin_system' => ['required', 'in:saflivo'],
            'payload' => ['required', 'array'],
            'payload.id' => ['required', 'string', 'max:64'],
            'payload.name' => ['required', 'string', 'max:191'],
            'payload.code' => ['required', 'string', 'max:191'],
            'payload.parent_id' => ['nullable'],
            'payload.is_active' => ['required', 'boolean'],
            'payload.updated_at' => ['nullable', 'date'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        if ((string) $data['payload']['id'] !== (string) $data['entity_id']) {
            return response()->json([
                'success' => false,
                'message' => 'The entity ID does not match the payload ID.',
            ], 422);
        }

        if ($data['payload']['parent_id'] !== null) {
            return response()->json([
                'success' => false,
                'message' => 'Saradhi units do not support parent-child hierarchy.',
            ], 422);
        }

        try {
            return response()->json($receiver->handle($data), 200);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'The integration event could not be processed.',
            ], 500);
        }
    }
}
