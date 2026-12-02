<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only the usernames in services.data_quality.users (DATA_QUALITY_USERS) may use the Data
 * Quality menu.
 */
class DataQualityAccess
{
    public static function allows($user): bool
    {
        if (!$user) {
            return false;
        }

        $allowed = array_map('mb_strtolower', config('services.data_quality.users', []));

        return in_array(mb_strtolower(trim((string) $user->username)), $allowed, true);
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!self::allows($request->user())) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Data Quality is not available for this account.',
            ], 403);
        }

        return $next($request);
    }
}
