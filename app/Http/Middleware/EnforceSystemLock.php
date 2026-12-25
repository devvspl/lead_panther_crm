<?php

namespace App\Http\Middleware;

use App\Support\SystemLock;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceSystemLock
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! SystemLock::isLocked()) {
            return $next($request);
        }

        if ($request->is('system-unlock', 'system-unlock/*')) {
            return $next($request);
        }

        $user = $request->user();
        $isSuperAdmin = $user
            && $user->status === 'active'
            && $user->hasAnyRole(['Super Admin', 'super-admin']);

        if ($isSuperAdmin) {
            $isSystemLockLivewire = $request->is('livewire/update', 'livewire/*')
                && str_contains((string) $request->header('Referer', ''), '/admin/system-lock');

            if ($request->is('admin/system-lock', 'logout') || $isSystemLockLivewire) {
                return $next($request);
            }
        }

        $reason = SystemLock::reason();

        if ($request->expectsJson() || $request->is('api/*') || $request->is('livewire/*')) {
            return response()->json([
                'message' => $reason,
                'locked' => true,
            ], 503);
        }

        return response()->view('errors.system-locked', [
            'reason' => $reason,
        ], 503);
    }
}
