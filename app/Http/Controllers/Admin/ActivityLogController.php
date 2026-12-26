<?php

namespace App\Http\Controllers\Admin;

use App\Console\Commands\PruneSystemLogs;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class ActivityLogController extends Controller
{
    private const ALLOWED_ROLES = [
        'مدير النظام',
        'رئيس مجلس الإدارة',
        'رئيس مجلس الأدارة',
        'المدير التنفيذي',
        'مدير عام',
        'مدير الفرع',
        'مدير فرع',
        'نائب المدير',
    ];

    public function index(Request $request)
    {
        $user = auth()->user();
        $roleName = $user?->role?->name;
        $isAllowed = $user && (
            in_array($roleName, self::ALLOWED_ROLES, true)
            || $user->hasPermission('إدارة النظام')
        );

        if (!$isAllowed) {
            abort(403, 'غير مصرح لك بالوصول إلى سجل نشاطات النظام.');
        }

        $isSystemAdmin = $roleName === 'مدير النظام';

        $query = ActivityLog::withoutGlobalScope('branch_isolation')
            ->with(['user:id,name,role_id', 'user.role:id,name', 'branch:id,name']);

        // Only System Admin can see all branches. Others only see their branch.
        if (!$isSystemAdmin) {
            $query->where('activity_logs.branch_id', $user->branch_id);
        }

        // Apply filters
        if ($request->filled('action')) {
            $query->where('action', $request->action);
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }

        if ($request->filled('department_id')) {
            $query->whereHas('user.employee', function ($q) use ($request) {
                $q->where('department_id', $request->department_id);
            });
        }

        if ($request->filled('table_name')) {
            $query->where('table_name', $request->table_name);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', function ($uq) use ($search) {
                    $uq->where('name', 'like', "%{$search}%");
                })->orWhere('table_name', 'like', "%{$search}%")
                  ->orWhere('action', 'like', "%{$search}%");
            });
        }

        $logs = $query->latest()->paginate(15)->withQueryString();

        // Get unique table names for the filter dropdown
        $tables = ActivityLog::select('table_name')->distinct()->pluck('table_name');

        $branches = [];
        $departments = [];

        if ($isSystemAdmin) {
            $branches = Branch::select('id', 'name')->get();
            $departments = Department::select('id', 'name')->get();
        } else {
            $departments = Department::where('branch_id', $user->branch_id)->select('id', 'name')->get();
        }

        $logStats = null;
        $retentionSettings = null;
        if ($isSystemAdmin) {
            $logStats = [
                'activity_logs' => Schema::hasTable('activity_logs') ? DB::table('activity_logs')->count() : 0,
                'user_login_logs' => Schema::hasTable('user_login_logs') ? DB::table('user_login_logs')->count() : 0,
                'sync_logs' => Schema::hasTable('sync_logs') ? DB::table('sync_logs')->count() : 0,
                'slow_queries' => Schema::hasTable('slow_queries') ? DB::table('slow_queries')->count() : 0,
            ];
            $retentionSettings = PruneSystemLogs::getRetentionSettings();
        }

        return Inertia::render('Admin/ActivityLogs/Index', [
            'logs' => $logs,
            'filters' => $request->only(['search', 'action', 'table_name', 'date_from', 'date_to', 'branch_id', 'department_id']),
            'tables' => $tables,
            'branches' => $branches,
            'departments' => $departments,
            'isSystemAdmin' => $isSystemAdmin,
            'logStats' => $logStats,
            'retentionSettings' => $retentionSettings,
        ]);
    }

    public function updateRetentionSettings(Request $request)
    {
        $validated = $request->validate([
            'log_retention_activity_days'   => ['required', 'integer', 'min:7', 'max:3650'],
            'log_retention_login_days'      => ['required', 'integer', 'min:7', 'max:3650'],
            'log_retention_sync_days'       => ['required', 'integer', 'min:7', 'max:3650'],
            'log_retention_slow_query_days' => ['required', 'integer', 'min:7', 'max:3650'],
            'log_archive_before_prune'      => ['required', 'boolean'],
        ]);

        Setting::set('log_retention_activity_days', (string) $validated['log_retention_activity_days'], 'integer');
        Setting::set('log_retention_login_days', (string) $validated['log_retention_login_days'], 'integer');
        Setting::set('log_retention_sync_days', (string) $validated['log_retention_sync_days'], 'integer');
        Setting::set('log_retention_slow_query_days', (string) $validated['log_retention_slow_query_days'], 'integer');
        Setting::set('log_archive_before_prune', $validated['log_archive_before_prune'] ? '1' : '0', 'boolean');

        return back()->with('success', 'تم حفظ إعدادات الاحتفاظ بالسجلات بنجاح.');
    }

    public function pruneNow()
    {
        Artisan::call('logs:prune');
        $output = trim(Artisan::output());

        return back()->with('success', $output !== '' ? $output : 'تم تنظيف وأرشفة السجلات القديمة بنجاح.');
    }
}
