<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ChairmanOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();
        if (! $user || ! $user->isChairman()) {
            abort(403, 'غير مصرح لك بالوصول لهذه الصفحة. هذه اللوحة مخصصة لرئيس مجلس الإدارة فقط.');
        }

        return $next($request);
    }
}
