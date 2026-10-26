<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Guest;
use App\Models\GuestTerminal;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Log;
use App\Services\Otp\ClientId;
use App\Services\Otp\Password;
use App\Services\Otp\OtpManager;

class GuestTerminalApiController extends Controller
{
    public function pairing(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'code' => ['required', 'digits:8'],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        }

        $device = GuestTerminal::query()
            ->where('pairing_code', $request->code)
            ->where('is_active', true)
            ->first();

        if (!$device || !$device->pairingCodeIsValid()) {
            return response()->json([
                'message' => 'Код привязки не найден или истёк'
            ], 404);
        }

        $token = $device->issueToken();
        $device->forceFill(['pairing_code_used_at' => now()])->save();

        Log::info('Гостевой терминал: устройство привязано', [
            'device_id' => $device->id,
        ]);

        return response()->json([
            'token' => $token,
            'device' => [
                'id' => $device->id,
                'name' => $device->name,
            ],
        ]);
    }

    public function config(Request $request): JsonResponse
    {
        $device = $request->attributes->get('guest_terminal');

        return response()->json([
            'device' => [
                'id' => $device->id,
                'name' => $device->name,
            ],
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function auth(Request $request, OtpManager $otpManager): JsonResponse|Response
    {
        try {
            $request->validate([
                'phone' => 'required|string|max:20',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        }

        $normalizedPhone = Guest::normalizePhone($request->phone);

        if ($normalizedPhone === '') {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => ['phone' => ['Phone number must contain digits.']]
            ], 422);
        }

        $guest = Guest::query()->where('phone_normalized', $normalizedPhone)->first();

        if (!$guest) {
            return response()->json([
                'message' => 'Guest not found.',
                'errors' => [
                    'phone' => ['Guest with this phone number not found.']
                ]
            ], 404);
        }
        $now = Carbon::now();
        if ($guest['entry_start'] !== null && $now->lt($guest['entry_start'])) {
            return response()->json([
                'message' => 'Guest invite is not yet active.',
                'errors' => ['phone' => ['Invite for this phone number is not yet valid.']]
            ], 403);
        }

        if ($guest['entry_end'] !== null && $now->gt($guest['entry_end'])) {
            return response()->json([
                'message' => 'Guest invite has expired.',
                'errors' => ['phone' => ['Invite for this phone number has expired.']]
            ], 410);
        }

        $otp = $otpManager->driver();
        $otp->send(new ClientId($normalizedPhone));

        Log::info('Гостевой терминал: запрошен звонок', [
            'device_id' => $request->attributes->get('guest_terminal')?->id,
            'phone' => $normalizedPhone,
        ]);

        return response()->json(null, 204);
    }

    public function confirm(Request $request, OtpManager $otpManager): JsonResponse
    {
        try {
            $request->validate([
                'phone' => 'required|string',
                'code' => 'required|string'
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => $e->errors()
            ], 422);
        }

        $normalizedPhone = Guest::normalizePhone($request->phone);

        if ($normalizedPhone === '') {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => ['phone' => ['Phone number must contain digits.']]
            ], 422);
        }

        $guest = Guest::query()->where('phone_normalized', $normalizedPhone)->first();

        if (!$guest) {
            return response()->json([
                'message' => 'Guest access not requested for this phone.'
            ], 404);
        }

        $now = Carbon::now();
        if ($guest['entry_start'] !== null && $now->lt($guest['entry_start'])) {
            return response()->json([
                'message' => 'Guest invite is not yet active.',
                'errors' => ['phone' => ['Invite for this phone number is not yet valid.']]
            ], 403);
        }

        if ($guest['entry_end'] !== null && $now->gt($guest['entry_end'])) {
            return response()->json([
                'message' => 'Guest invite has expired.',
                'errors' => ['phone' => ['Invite for this phone number has expired.']]
            ], 410);
        }

        $otp = $otpManager->driver();
        $check = $otp->check(new ClientId($normalizedPhone), new Password($request->code));
        if ($check) {
            return response()->json([
                'status' => 'accepted',
                'guest_id' => $guest->id,
                'guest_data' => [
                    'id' => $guest->id,
                    'external_id' => $guest->external_id,
                    'full_name' => $guest->full_name,
                    'phone' => $guest->phone,
                    'entry_start' => $guest->entry_start,
                    'entry_end' => $guest->entry_end,
                ]
            ]);
        }

        return response()->json([
            'status' => 'rejected'
        ]);
    }

    public function storePhotos(Request $request, $id): JsonResponse|Response
    {
        $guest = Guest::find($id);
        if (!$guest) {
            return response()->json(['message' => 'Guest not found.'], 404);
        }

        try {
            $request->validate([
                'photos' => 'required|array|max:8',
                'photos.*.photo' => [
                    'required',
                    'string',
                    'max:262144',
                    function ($attribute, $value, $fail) {
                        $base64 = Str::after($value, 'base64,');

                        if ($base64 === '' || base64_decode($base64, true) === false) {
                            $fail('The photo field must be a valid base64 string.');
                        }
                    },
                ],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => $e->errors()
            ], 422);
        }

        $savedPaths = [];

        foreach ($request->photos as $index => $photoData) {
            $base64Data = Str::after($photoData['photo'], 'base64,');
            $imageData = base64_decode($base64Data);
            $filename = "guest_{$guest->id}_photo_{$index}_" . time() . ".jpg";
            $path = "guests/photos/{$filename}";

            Storage::disk('public')->put($path, $imageData);
            $savedPaths[] = $path;
        }

        $guest->update([
            'photo' => $savedPaths
        ]);

        $this->addGuestToSkud($guest);

        return response()->noContent();
    }

    protected function addGuestToSkud(Guest $guest): void
    {
        try {
            if (!class_exists(\GrapesLabs\PinvideoSkud\Models\SkudController::class)) {
                return;
            }

            $controllers = \GrapesLabs\PinvideoSkud\Models\SkudController::all();
            $images = [];

            if (!empty($guest->photo)) {
                foreach ($guest->photo as $photoPath) {
                    $fullPath = Storage::disk('public')->path($photoPath);
                    if (file_exists($fullPath)) {
                        $binaryContent = file_get_contents($fullPath);

                        if ($this->isBase64Encoded($binaryContent)) {
                            $binaryContent = base64_decode($binaryContent);
                        }

                        $images[] = [
                            'id' => pathinfo($photoPath, PATHINFO_FILENAME),
                            'content' => $binaryContent
                        ];
                    }
                }
            }

            foreach ($controllers as $controller) {
                try {
                    $skudUid = 'guest_' . $guest->id;

                    $key = new \GrapesLabs\PinvideoSkud\Keys\FaceIdKey(
                        uid: $skudUid,
                        images: $images,
                        name: $guest->full_name ?: 'Guest ' . $guest->phone
                    );

                    $skudController = \GrapesLabs\PinvideoSkud\ControllerFactory::create($controller);
                    $skudController->writeKeys([$key]);

                } catch (\Exception $e) {
                    Log::error('SKUD controller error for guest ' . $guest->id . ': ' . $e->getMessage());
                }
            }

        } catch (\Exception $e) {
            Log::error('SKUD integration failed for guest ' . $guest->id);
        }
    }

    protected function isBase64Encoded(string $data): bool
    {
        $decoded = base64_decode($data, true);
        if ($decoded === false) {
            return false;
        }

        return base64_encode($decoded) === $data;
    }
}
