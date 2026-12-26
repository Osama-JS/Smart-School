<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\DatabaseBackupService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class BackupController extends Controller
{
    private string $backupDirectory;

    public function __construct()
    {
        $this->backupDirectory = storage_path('app/backups');
    }

    public function index(DatabaseBackupService $backupService)
    {
        if (!File::exists($this->backupDirectory)) {
            File::makeDirectory($this->backupDirectory, 0755, true);
        }

        $files = array_values(array_filter(
            File::files($this->backupDirectory),
            fn ($file) => $backupService->isSupportedBackupFilename($file->getFilename())
        ));

        $backups = array_map(function ($file) use ($backupService) {
            $sizeBytes = $file->getSize();
            $mtime = $file->getMTime();
            $meta = $backupService->getFileMetadata($file->getPathname());

            return [
                'name'          => $file->getFilename(),
                'size'          => $this->formatSizeUnits($sizeBytes),
                'size_bytes'    => $sizeBytes,
                'date'          => Carbon::createFromTimestamp($mtime)->format('Y-m-d H:i:s'),
                'timestamp'     => $mtime,
                'age'           => Carbon::createFromTimestamp($mtime)->diffForHumans(),
                'is_compressed' => $meta['is_compressed'],
                'is_encrypted'  => $meta['is_encrypted'],
                'type_label'    => $meta['type_label'],
            ];
        }, $files);

        // Sort newest first
        usort($backups, fn ($a, $b) => $b['timestamp'] <=> $a['timestamp']);

        // Stats
        $totalSize = array_sum(array_column($backups, 'size_bytes'));
        $latestDate = count($backups) > 0
            ? Carbon::createFromTimestamp($backups[0]['timestamp'])->diffForHumans()
            : null;

        $settings = $backupService->getBackupSettings();

        return Inertia::render('Admin/Backups/Index', [
            'backups' => $backups,
            'stats' => [
                'total_count'       => count($backups),
                'total_size'        => $this->formatSizeUnits($totalSize),
                'latest_backup_age' => $latestDate,
                'backup_directory'  => $this->backupDirectory,
                'max_upload_size'   => ini_get('upload_max_filesize') ?: '2M',
            ],
            'settings' => $settings,
            'offsite_configured' => $backupService->isOffsiteDiskConfigured($settings['backup_offsite_disk']),
        ]);
    }

    public function store(DatabaseBackupService $backupService)
    {
        try {
            $filename = $backupService->createBackup('backups');
            $path = storage_path("app/backups/{$filename}");
            $size = File::exists($path) ? $this->formatSizeUnits(File::size($path)) : 'N/A';

            return back()->with('success', "تم إنشاء النسخة الاحتياطية بنجاح: {$filename} ({$size})");
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function updateSettings(Request $request, DatabaseBackupService $backupService)
    {
        $validated = $request->validate([
            'backup_auto_enabled'    => ['required', 'boolean'],
            'backup_compress'        => ['required', 'boolean'],
            'backup_encrypt'         => ['required', 'boolean'],
            'backup_retention_days'  => ['required', 'integer', 'min:1', 'max:365'],
            'backup_min_keep'        => ['required', 'integer', 'min:1', 'max:50'],
            'backup_offsite_enabled' => ['required', 'boolean'],
        ], [
            'backup_retention_days.min' => 'مدة الاحتفاظ يجب أن تكون يوماً واحداً على الأقل.',
            'backup_retention_days.max' => 'مدة الاحتفاظ لا تتجاوز 365 يوماً.',
            'backup_min_keep.min'       => 'الحد الأدنى للنسخ المحفوظة يجب أن يكون 1 على الأقل.',
            'backup_min_keep.max'       => 'الحد الأدنى للنسخ المحفوظة لا يتجاوز 50.',
        ]);

        if ($validated['backup_offsite_enabled'] && !$backupService->isOffsiteDiskConfigured()) {
            return back()->withErrors([
                'backup_offsite_enabled' => 'لا يمكن تفعيل الرفع السحابي قبل ضبط بيانات S3 / R2 في ملف .env.',
            ]);
        }

        Setting::set('backup_auto_enabled', $validated['backup_auto_enabled'] ? '1' : '0', 'boolean');
        Setting::set('backup_compress', $validated['backup_compress'] ? '1' : '0', 'boolean');
        Setting::set('backup_encrypt', $validated['backup_encrypt'] ? '1' : '0', 'boolean');
        Setting::set('backup_retention_days', (string) $validated['backup_retention_days'], 'integer');
        Setting::set('backup_min_keep', (string) $validated['backup_min_keep'], 'integer');
        Setting::set('backup_offsite_enabled', $validated['backup_offsite_enabled'] ? '1' : '0', 'boolean');

        return back()->with('success', 'تم حفظ إعدادات النسخ الاحتياطي التلقائي بنجاح.');
    }

    public function prune(DatabaseBackupService $backupService)
    {
        $settings = $backupService->getBackupSettings();
        $result = $backupService->pruneOldBackups(
            $settings['backup_retention_days'],
            $settings['backup_min_keep'],
            'backups'
        );

        $deletedCount = count($result['deleted']);
        $freed = $this->formatSizeUnits($result['freed_bytes']);

        if ($deletedCount === 0) {
            return back()->with('success', "لا توجد نسخ قديمة تتجاوز {$settings['backup_retention_days']} يوماً (المحفوظ حالياً: {$result['kept']}).");
        }

        Log::info('Old backups pruned manually', [
            'user_id' => auth()->id(),
            'deleted' => $result['deleted'],
            'kept'    => $result['kept'],
            'freed'   => $freed,
        ]);

        return back()->with('success', "تم حذف {$deletedCount} نسخة قديمة وتوفير {$freed} (تبقى {$result['kept']} نسخة).");
    }

    public function download($filename, DatabaseBackupService $backupService)
    {
        // Security: strip directory traversal & verify supported extension
        $rawFilename = (string) $filename;
        $safeFilename = basename($rawFilename);
        if ($safeFilename !== $rawFilename || !$backupService->isSupportedBackupFilename($safeFilename)) {
            abort(404, 'الملف غير موجود.');
        }

        $path = $this->backupDirectory . '/' . $safeFilename;

        if (!File::exists($path)) {
            abort(404, 'الملف غير موجود.');
        }

        return response()->download($path);
    }

    public function destroy($filename, DatabaseBackupService $backupService)
    {
        // Security: strip directory traversal & verify supported extension
        $rawFilename = (string) $filename;
        $safeFilename = basename($rawFilename);
        if ($safeFilename !== $rawFilename || !$backupService->isSupportedBackupFilename($safeFilename)) {
            abort(404, 'الملف غير موجود.');
        }

        $path = $this->backupDirectory . '/' . $safeFilename;

        if (File::exists($path)) {
            File::delete($path);
            return back()->with('success', "تم حذف النسخة الاحتياطية ({$safeFilename}) بنجاح.");
        }

        return back()->with('error', 'الملف غير موجود.');
    }

    public function destroyAll(Request $request, DatabaseBackupService $backupService)
    {
        $request->validate([
            'password' => ['required', 'string'],
        ], [
            'password.required' => 'يرجى إدخال كلمة المرور لتأكيد حذف جميع النسخ الاحتياطية.',
        ]);

        if (!Hash::check($request->input('password'), $request->user()->password)) {
            return back()->withErrors(['password' => 'كلمة المرور غير صحيحة.']);
        }

        if (!File::exists($this->backupDirectory)) {
            return back()->with('error', 'مجلد النسخ الاحتياطية غير موجود.');
        }

        $files = array_values(array_filter(
            File::files($this->backupDirectory),
            fn ($file) => $backupService->isSupportedBackupFilename($file->getFilename())
        ));
        $count = count($files);

        foreach ($files as $file) {
            File::delete($file->getPathname());
        }

        Log::warning('All database backups deleted', [
            'user_id'   => $request->user()->id,
            'user_name' => $request->user()->name,
            'count'     => $count,
        ]);

        return back()->with('success', "تم حذف جميع النسخ الاحتياطية ({$count} نسخة) بنجاح.");
    }

    public function restoreInternal(Request $request, $filename, DatabaseBackupService $backupService)
    {
        $request->validate([
            'password' => ['required', 'string'],
        ], [
            'password.required' => 'يرجى إدخال كلمة المرور لتأكيد عملية الاستعادة.',
        ]);

        if (!Hash::check($request->input('password'), $request->user()->password)) {
            return back()->withErrors(['password' => 'كلمة المرور غير صحيحة.']);
        }

        $rawFilename = (string) $filename;
        $safeFilename = basename($rawFilename);
        if ($safeFilename !== $rawFilename || !$backupService->isSupportedBackupFilename($safeFilename)) {
            return back()->with('error', 'ملف النسخة الاحتياطية غير موجود أو صيغته غير مدعومة.');
        }

        $path = $this->backupDirectory . '/' . $safeFilename;

        if (!File::exists($path)) {
            return back()->with('error', 'ملف النسخة الاحتياطية غير موجود.');
        }

        try {
            $safetyBackup = $backupService->restoreBackup($path);

            Log::info('Database restored from internal backup', [
                'user_id'       => $request->user()->id,
                'user_name'     => $request->user()->name,
                'backup_file'   => $safeFilename,
                'safety_backup' => $safetyBackup,
            ]);

            return back()->with('success', "تمت استعادة النسخة ({$safeFilename}) بنجاح. تم حفظ نسخة أمان تلقائية: {$safetyBackup}");
        } catch (\Exception $e) {
            Log::error('Internal database restore failed', [
                'user_id'     => $request->user()->id,
                'backup_file' => $safeFilename,
                'error'       => $e->getMessage(),
            ]);
            return back()->with('error', $e->getMessage());
        }
    }

    public function restoreExternal(Request $request, DatabaseBackupService $backupService)
    {
        $request->validate([
            'password'    => ['required', 'string'],
            'backup_file' => ['required', 'file'],
            'save_copy'   => ['nullable', 'boolean'],
        ], [
            'password.required'    => 'يرجى إدخال كلمة المرور لتأكيد عملية الاستعادة.',
            'backup_file.required' => 'يرجى اختيار ملف النسخة الاحتياطية (.sql / .sql.gz / .sql.gz.enc).',
            'backup_file.file'     => 'الملف المرفوع غير صالح.',
        ]);

        if (!Hash::check($request->input('password'), $request->user()->password)) {
            return back()->withErrors(['password' => 'كلمة المرور غير صحيحة.']);
        }

        $uploadedFile = $request->file('backup_file');
        $originalFilename = $uploadedFile->getClientOriginalName();
        if (!$backupService->isSupportedBackupExtension($originalFilename)) {
            return back()->withErrors(['backup_file' => 'الصيغ المدعومة فقط: .sql أو .sql.gz أو .sql.gz.enc']);
        }

        if (!File::exists($this->backupDirectory)) {
            File::makeDirectory($this->backupDirectory, 0755, true);
        }

        $saveCopy = $request->boolean('save_copy', false);
        $cleanOriginal = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($originalFilename));

        // Preserve exact compound suffix (.sql.gz.enc / .sql.gz / .sql)
        $suffix = '.sql';
        if (str_ends_with(strtolower($cleanOriginal), '.sql.gz.enc')) {
            $suffix = '.sql.gz.enc';
        } elseif (str_ends_with(strtolower($cleanOriginal), '.sql.gz')) {
            $suffix = '.sql.gz';
        }

        $storedName = $saveCopy
            ? 'external_' . date('Y-m-d_H-i-s') . '_' . $cleanOriginal
            : '.temp_restore_' . uniqid() . $suffix;

        $targetPath = $this->backupDirectory . '/' . $storedName;

        try {
            $uploadedFile->move($this->backupDirectory, $storedName);
            $safetyBackup = $backupService->restoreBackup($targetPath);

            Log::info('Database restored from external backup', [
                'user_id'       => $request->user()->id,
                'user_name'     => $request->user()->name,
                'original_file' => $originalFilename,
                'saved_as'      => $saveCopy ? $storedName : null,
                'safety_backup' => $safetyBackup,
            ]);

            $msg = "تمت استعادة النسخة الخارجية ({$originalFilename}) بنجاح. تم حفظ نسخة أمان تلقائية: {$safetyBackup}";
            return back()->with('success', $msg);
        } catch (\Exception $e) {
            Log::error('External database restore failed', [
                'user_id'       => $request->user()->id,
                'original_file' => $originalFilename,
                'error'         => $e->getMessage(),
            ]);
            return back()->with('error', $e->getMessage());
        } finally {
            if (!$saveCopy && File::exists($targetPath)) {
                File::delete($targetPath);
            }
        }
    }

    private function formatSizeUnits(int $bytes): string
    {
        if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2) . ' GB';
        if ($bytes >= 1048576)    return number_format($bytes / 1048576, 2) . ' MB';
        if ($bytes >= 1024)       return number_format($bytes / 1024, 2) . ' KB';
        if ($bytes > 1)           return $bytes . ' bytes';
        if ($bytes === 1)         return '1 byte';
        return '0 bytes';
    }
}
