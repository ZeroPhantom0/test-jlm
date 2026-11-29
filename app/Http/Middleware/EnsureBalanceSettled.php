<?php
// app/Http/Middleware/EnsureBalanceSettled.php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locks the tenant Services pages (Maintenance, Room Change, Stay Extension)
 * while the tenant still has a remaining balance in Billing.
 */
class EnsureBalanceSettled
{
    public const MESSAGE = 'Services are unavailable while you have a remaining balance. '
        . 'Please settle your balance in full to access Maintenance, Room Change and Stay Extension.';

    public const NO_STAY_MESSAGE = 'Services are available during an active stay. '
        . 'Reserve a room to use Maintenance, Room Change and Stay Extension.';

    /** Same rule as the navbar (Tenant::canUseServices). */
    public function handle(Request $request, Closure $next): Response
    {
        $userId = $request->user()?->id;

        $message = match (true) {
            ! $userId                              => null,
            Tenant::activeStay($userId) === null   => self::NO_STAY_MESSAGE,
            Tenant::hasUnsettledBalance($userId)   => self::MESSAGE,
            default                                => null,
        };

        if ($message) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['message' => $message], 403);
            }

            // Bills are settled from the Reservations page (Pay Now)
            return redirect()->route('tenants.reservations')->with('error', $message);
        }

        return $next($request);
    }
}
