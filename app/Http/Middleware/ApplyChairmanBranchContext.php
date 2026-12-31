<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplyChairmanBranchContext
{
    /**
     * Apply the session-selected active branch in memory for the Board Chairman
     * so all branch-scoped operational screens work seamlessly across any branch
     * without mutating the user's persisted branch_id in the database.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $user->loadMissing('role');

            if ($user->canManageExecutive()) {
                $selected = $request->session()->get('chairman_active_branch_id', 'all');

                if ($selected && $selected !== 'all') {
                    $branch = Branch::find((int) $selected);
                    if ($branch) {
                        $user->branch_id = $branch->id;
                        $user->syncOriginalAttribute('branch_id');
                        $user->setRelation('branch', $branch);
                    } else {
                        $request->session()->put('chairman_active_branch_id', 'all');
                        $selected = 'all';
                    }
                }

                if (! $selected || $selected === 'all') {
                    $globalRoutes = [
                        'dashboard',
                        'executive',
                        'executive/*',
                        'hr/branches',
                        'hr/branches/*',
                        'logout',
                        'profile',
                        'profile/*',
                        'auth/*',
                        'admin/*',
                        'notifications',
                        'notifications/*',
                        'news',
                        'news/*',
                        'api/*',
                    ];

                    if (! $request->is(...$globalRoutes)) {
                        if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                                return response()->json([
                                    'message' => 'يرجى اختيار فرع محدد من محوّل الفروع في الشريط العلوي قبل تنفيذ هذا الإجراء.',
                                ], 422);
                            }

                            return redirect()->back()->with(
                                'error',
                                'يرجى اختيار فرع محدد من محوّل الفروع في الشريط العلوي قبل تنفيذ عمليات الإضافة أو التعديل.'
                            );
                        }

                        // When Chairman opens a branch-scoped operational screen directly while in "all" mode,
                        // ensure branch_id points to a valid active branch in memory if currently null.
                        if (! $user->branch_id) {
                            $fallback = Branch::where('is_active', true)->orderBy('id')->first() ?? Branch::orderBy('id')->first();
                            if ($fallback) {
                                $user->branch_id = $fallback->id;
                                $user->syncOriginalAttribute('branch_id');
                                $user->setRelation('branch', $fallback);
                            }
                        }
                    }
                }
            }
        }

        return $next($request);
    }
}
