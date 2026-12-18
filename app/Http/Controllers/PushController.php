<?php

namespace App\Http\Controllers;

use App\Services\PushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A fellow's device turning phone notifications on or off (see PushService). */
class PushController extends Controller
{
    public function __construct(protected PushService $push) {}

    public function store(Request $request): JsonResponse
    {
        // An admin looking at a fellow's account must never get that fellow's notifications on their own device.
        if (!$this->push->enabled() || $request->session()->has('impersonate_original_id')) {
            return response()->json(['ok' => false], 409);
        }
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'url:https', 'max:1000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);
        $this->push->subscribe($request->user(), $data, $request->userAgent());

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1000']]);
        $this->push->unsubscribe($request->user(), $data['endpoint']);

        return response()->json(['ok' => true]);
    }
}
