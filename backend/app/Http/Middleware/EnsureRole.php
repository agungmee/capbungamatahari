<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * RBAC admin: user sudah divalidasi auth:sanctum, tinggal cek role.
 * Pakai: ->middleware('role:super_admin,admin')
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, $roles, true)) {
            return response()->json([
                'data' => null,
                'meta' => null,
                'errors' => ['message' => 'Anda tidak memiliki akses untuk melakukan aksi ini.'],
            ], 403);
        }

        return $next($request);
    }
}
