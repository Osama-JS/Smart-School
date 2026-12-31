<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ChairmanOnly
{
    public function handle(Request $request, Closure $next, string $ability = 'manage'): Response
    {
        $user = auth()->user();
        if (! $user) {
            abort(403, 'غير مصرح لك بالوصول لهذه الصفحة. هذه اللوحة مخصصة لرئيس مجلس الإدارة فقط.');
        }

        $allowed = match ($ability) {
            'view'   => $user->canViewExecutive(),
            'export' => $user->canExportExecutive(),
            default  => $user->canManageExecutive(),
        };

        if ($allowed) {
            return $next($request);
        }

        abort(403, 'غير مصرح لك بالوصول لهذه الصفحة. هذه اللوحة مخصصة لرئيس مجلس الإدارة فقط.');
    }
}
