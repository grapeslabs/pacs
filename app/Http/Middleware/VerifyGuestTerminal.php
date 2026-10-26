<?php

namespace App\Http\Middleware;

use App\Models\GuestTerminal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyGuestTerminal
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->header('X-Device-Token');

        if (!$token) {
            return response()->json(['message' => 'Не указан токен устройства'], 401);
        }

        $device = GuestTerminal::query()
            ->where('token_hash', hash('sha256', $token))
            ->first();

        if (!$device) {
            return response()->json(['message' => 'Неверный токен устройства'], 401);
        }

        if (!$device->is_active) {
            return response()->json(['message' => 'Устройство деактивировано'], 403);
        }

        if ($device->last_seen_at === null || $device->last_seen_at->lt(now()->subMinute())) {
            $device->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        $request->attributes->add(['guest_terminal' => $device]);

        return $next($request);
    }
}
