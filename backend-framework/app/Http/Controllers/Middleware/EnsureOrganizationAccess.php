<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureOrganizationAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $organizationId = $request->header('X-Organization-Id');

        if (!is_numeric($organizationId) || (int) $organizationId < 1) {
            return response()->json([
                'message' => 'A valid X-Organization-Id header is required.',
            ], 422);
        }

        $membership = DB::table('organization_user')
            ->where('organization_id', (int) $organizationId)
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->exists();

        if (!$membership) {
            return response()->json([
                'message' => 'You do not have access to this organization.',
            ], 403);
        }

        $request->attributes->set(
            'organization_id',
            (int) $organizationId
        );

        return $next($request);
    }
}