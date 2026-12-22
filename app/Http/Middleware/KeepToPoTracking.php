<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * PO Tracking is its own system: a user whose only role is po_tracking reaches
 * that module and their own account, and no BOM / OCR screen or file, even by
 * typing its address.
 *
 * An allow list, so a screen added elsewhere later is closed to them too.
 */
class KeepToPoTracking
{
    private const ALLOWED = [
        'po_tracking.*', 'dashboard', 'profile.*', 'notifications.*',
        'password.*', 'verification.*', 'login', 'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->getRoleNames()->all() === ['po_tracking']) {
            // password.confirm has no name on its POST, so its address is allowed too.
            abort_unless($request->routeIs(...self::ALLOWED) || $request->is('/', 'confirm-password'), 403);
        }

        return $next($request);
    }
}
