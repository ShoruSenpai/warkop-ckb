<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckApiRole
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        if (!in_array($request->user()?->role, $roles, true)) {
            $response = [
                "success" => false,
                "message" => "Anda tidak memiliki izin untuk mengakses resource ini.",
            ];

            if ($request->is("api/employee/*")) {
                $response["code"] = "FORBIDDEN";
            }

            return response()->json($response, 403);
        }

        return $next($request);
    }
}
