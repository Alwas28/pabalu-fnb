<?php

namespace App\Http\Middleware;

use App\Enums\Feature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route hanya bisa dibuka bila paket langganan bisnis aktif memuat fitur tersebut.
 * Pemakaian: ->middleware('feature:excel_export').
 *
 * Web: diarahkan ke halaman Langganan (owner) dengan pesan; API / pengguna lain: 403.
 */
class EnsureFeature
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $feature = Feature::from($feature);
        $business = $request->user()?->activeBusiness();

        if ($business === null || $business->hasFeature($feature)) {
            return $next($request);
        }

        $message = "Fitur {$feature->label()} tidak termasuk paket {$business->entitlements()->planName()}. Upgrade paket untuk memakainya.";

        if (! $request->expectsJson() && ! $request->is('api/*') && $request->user()->can('subscription.manage')) {
            return redirect()->route('subscription')->with('toast', $message);
        }

        abort(403, $message);
    }
}
