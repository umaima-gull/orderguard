<?php

namespace App\Http\Middleware;

use App\Models\Store;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next)
    {
        // API hamesha JSON jawab de (errors bhi)
        $request->headers->set('Accept', 'application/json');

        $token = $request->bearerToken();
        if (!$token) {
            return response()->json([
                'error' => 'missing_api_key',
                'message' => 'Send the header: Authorization: Bearer YOUR_API_KEY',
            ], 401);
        }

        $key = DB::table('api_keys')->where('key_hash', hash('sha256', $token))->whereNull('revoked_at')->first();
        $store = $key ? Store::find($key->store_id) : null;

        if (!$key || !$store) {
            return response()->json(['error' => 'invalid_api_key', 'message' => 'This API key is invalid or revoked.'], 401);
        }

        DB::table('api_keys')->where('id', $key->id)->update(['last_used_at' => now()]);
        $request->attributes->set('api_store', $store);

        return $next($request);
    }
}