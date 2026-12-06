<?php

declare(strict_types=1);

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\UserInvite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserInviteController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $this->authorize('settings.roles.edit');

        $validated = $request->validateForm([
            'email' => 'nullable|string|email|max:255',
            'expires_in_hours' => 'nullable|integer|min:1|max:720',
        ]);

        $tenantId = $request->user()->tenant_id ?? null;
        $hours = isset($validated['expires_in_hours']) ? (int) $validated['expires_in_hours'] : null;

        $issued = UserInvite::issue(
            $validated['email'] ?? null,
            (int) $request->user()->id,
            $tenantId !== null ? (int) $tenantId : null,
            $hours
        );

        return response()->json([
            'invite_token' => $issued['plain_token'],
            'expires_at' => $issued['invite']->expires_at->toIso8601String(),
            'email' => $issued['invite']->email,
        ], 201);
    }
}
