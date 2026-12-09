<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();
        $allowed = match ($role) {
            'admin' => $user?->isAdmin() ?? false,
            'manager' => $user?->canManageAccess() ?? false,
            default => $user !== null && in_array($user->role, explode(',', $role), true),
        };

        if (! $allowed) {
            if ($user) {
                return redirect()->route($user->isAdmin() ? 'schedule.index' : 'public.beranda');
            }

            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }
}
