<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BranchManagementAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();
        $isSystemAdmin = $user && $user->role && $user->role->name === 'مدير النظام';
        $isChairman = $user && $user->isChairman();

        if (! $isSystemAdmin && ! $isChairman) {
            abort(403, 'غير مصرح لك بالوصول لإدارة الفروع. هذه الصفحة مخصصة لمدير النظام ورئيس مجلس الإدارة فقط.');
        }

        return $next($request);
    }
}
