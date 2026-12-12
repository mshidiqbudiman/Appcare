<?php
namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser {
    public function handle(Request $request, Closure $next): Response {
        if (!$request->user() || !User::whereKey($request->user()->id)->where('is_active',true)->exists()) {
            return response()->json(['message'=>'Account is inactive.'],403);
        }
        return $next($request);
    }
}
