<?php

namespace Modules\Integration\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyIntegrationSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $configuredKey = (string) config('integration.integration_key', '');
        $secret = (string) config('integration.shared_secret', '');
        $providedKey = (string) $request->header('X-Integration-Key', '');
        $timestamp = (string) $request->header('X-Integration-Timestamp', '');
        $providedSignature = (string) $request->header('X-Integration-Signature', '');

        if ($configuredKey === '' || $secret === '') {
            return response()->json([
                'success' => false,
                'message' => 'Integration authentication is not configured.',
            ], 503);
        }

        if ($providedKey === '' || ! hash_equals($configuredKey, $providedKey)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid integration credentials.',
            ], 401);
        }

        if ($timestamp === '' || ! ctype_digit($timestamp)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid integration timestamp.',
            ], 401);
        }

        $tolerance = max(1, (int) config('integration.timestamp_tolerance_seconds', 300));

        if (abs(now()->timestamp - (int) $timestamp) > $tolerance) {
            return response()->json([
                'success' => false,
                'message' => 'Integration request has expired.',
            ], 401);
        }

        if ($providedSignature === '') {
            return response()->json([
                'success' => false,
                'message' => 'Missing integration signature.',
            ], 401);
        }

        $expectedSignature = hash_hmac(
            'sha256',
            $timestamp.'.'.$request->getContent(),
            $secret
        );

        if (! hash_equals($expectedSignature, $providedSignature)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid integration signature.',
            ], 401);
        }

        return $next($request);
    }
}
