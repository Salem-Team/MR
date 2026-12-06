<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DeploymentInfoController extends Controller
{
    public function manifest(Request $request): JsonResponse|Response
    {
        $token = (string) config('deploy.info_token', '');
        if ($token === '' || ! hash_equals($token, (string) $request->header('X-Deploy-Info-Token', ''))) {
            abort(404);
        }

        $path = storage_path('app/deployment_info.json');
        if (! is_file($path)) {
            return response()->json([
                'ok' => false,
                'message' => 'deployment_info.json missing (deploy not finished or legacy path)',
            ], 404);
        }

        $raw = file_get_contents($path);
        $decoded = json_decode((string) $raw, true);

        if (! is_array($decoded)) {
            return response()->json(['ok' => false, 'message' => 'invalid deployment_info.json'], 500);
        }

        return response()->json([
            'ok' => true,
            'git_sha' => $decoded['git_sha'] ?? null,
            'deployed_at' => $decoded['deployed_at'] ?? null,
            'vite_manifest_sha256' => $decoded['vite_manifest_sha256'] ?? '',
        ]);
    }
}
