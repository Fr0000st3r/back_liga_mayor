<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\UserOnboarding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OnboardingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $records = UserOnboarding::query()
            ->where('user_id', $request->user()->id)
            ->get(['tour_key', 'version', 'status', 'completed_at'])
            ->keyBy('tour_key')
            ->map(fn (UserOnboarding $item) => [
                'tourKey' => $item->tour_key,
                'version' => $item->version,
                'status' => $item->status,
                'completedAt' => $item->completed_at?->toISOString(),
            ]);

        return response()->json([
            'data' => $records,
        ]);
    }

    public function upsert(Request $request, string $tourKey): JsonResponse
    {
        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'string', 'in:completed,skipped'],
        ]);

        $record = UserOnboarding::updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'tour_key' => $tourKey,
            ],
            [
                'version' => $validated['version'],
                'status' => $validated['status'],
                'completed_at' => now(),
            ]
        );

        return response()->json([
            'data' => [
                'tourKey' => $record->tour_key,
                'version' => $record->version,
                'status' => $record->status,
                'completedAt' => $record->completed_at?->toISOString(),
            ],
        ]);
    }
}
