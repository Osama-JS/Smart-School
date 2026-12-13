<?php

namespace App\Http\Middleware;

use App\Models\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ChairmanOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();
        if (! $user) {
            abort(403, 'غير مصرح لك بالوصول لهذه الصفحة. هذه اللوحة مخصصة لرئيس مجلس الإدارة فقط.');
        }

        $user->loadMissing('role');

        if ($user->isChairman()) {
            return $next($request);
        }

        $role = $user->role;
        $isSystemAdmin = $role && in_array(trim((string) $role->name), Role::SYSTEM_ADMIN_NAMES, true);

        if ($role && ! $isSystemAdmin && $role->permissions()->whereIn('name', ['إدارة لوحة القيادة التنفيذية', 'executive.access'])->exists()) {
            return $next($request);
        }

        abort(403, 'غير مصرح لك بالوصول لهذه الصفحة. هذه اللوحة مخصصة لرئيس مجلس الإدارة فقط.');
    }
}
