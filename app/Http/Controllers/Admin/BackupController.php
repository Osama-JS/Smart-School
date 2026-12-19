<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use App\Services\DatabaseBackupService;
use Carbon\Carbon;

class BackupController extends Controller
{
    private string $backupDirectory;

    public function __construct()
    {
        $this->backupDirectory = storage_path('app/backups');
    }

    public function index()
    {
        if (!File::exists($this->backupDirectory)) {
            File::makeDirectory($this->backupDirectory, 0755, true);
        }

        $files = array_values(array_filter(
            File::files($this->backupDirectory),
            fn ($file) => strtolower($file->getExtension()) === 'sql'
        ));

        $backups = array_map(function ($file) {
            $sizeBytes = $file->getSize();
            $mtime = $file->getMTime();
            return [
                'name'        => $file->getFilename(),
                'size'        => $this->formatSizeUnits($sizeBytes),
                'size_bytes'  => $sizeBytes,
                'date'        => Carbon::createFromTimestamp($mtime)->format('Y-m-d H:i:s'),
                'timestamp'   => $mtime,
                'age'         => Carbon::createFromTimestamp($mtime)->diffForHumans(),
            ];
        }, $files);

        // Sort newest first
        usort($backups, fn($a, $b) => $b['timestamp'] <=> $a['timestamp']);

        // Stats
        $totalSize  = array_sum(array_column($backups, 'size_bytes'));
        $latestDate = count($backups) > 0
            ? Carbon::createFromTimestamp($backups[0]['timestamp'])->diffForHumans()
            : null;

        return Inertia::render('Admin/Backups/Index', [
            'backups'   => $backups,
            'stats'     => [
                'total_count'      => count($backups),
                'total_size'       => $this->formatSizeUnits($totalSize),
                'latest_backup_age'=> $latestDate,
                'backup_directory' => $this->backupDirectory,
                'max_upload_size'  => ini_get('upload_max_filesize') ?: '2M',
            ],
        ]);
    }

    public function store(DatabaseBackupService $backupService)
    {
        try {
            $filename = $backupService->createBackup('backups');
            $path = storage_path("app/backups/{$filename}");
            $size = File::exists($path) ? $this->formatSizeUnits(File::size($path)) : 'N/A';

            return back()->with('success', "✅ تم إنشاء النسخة الاحتياطية بنجاح: {$filename} ({$size})");
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function download($filename)
    {
        // Security: strip directory traversal
        $filename = basename($filename);
        $path = $this->backupDirectory . '/' . $filename;

        if (!File::exists($path)) {
            abort(404, 'الملف غير موجود.');
        }

        return response()->download($path);
    }

    public function destroy($filename)
    {
        // Security: strip directory traversal
        $filename = basename($filename);
        $path = $this->backupDirectory . '/' . $filename;

        if (File::exists($path)) {
            File::delete($path);
            return back()->with('success', "تم حذف النسخة الاحتياطية ({$filename}) بنجاح.");
        }

        return back()->with('error', 'الملف غير موجود.');
    }

    public function destroyAll()
    {
        if (!File::exists($this->backupDirectory)) {
            return back()->with('error', 'مجلد النسخ الاحتياطية غير موجود.');
        }

        $files = array_values(array_filter(
            File::files($this->backupDirectory),
            fn ($file) => strtolower($file->getExtension()) === 'sql'
        ));
        $count = count($files);

        foreach ($files as $file) {
            File::delete($file->getPathname());
        }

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

        $filename = basename($filename);
        $path = $this->backupDirectory . '/' . $filename;

        if (!File::exists($path)) {
            return back()->with('error', 'ملف النسخة الاحتياطية غير موجود.');
        }

        try {
            $safetyBackup = $backupService->restoreBackup($path);

            Log::info('Database restored from internal backup', [
                'user_id'       => $request->user()->id,
                'user_name'     => $request->user()->name,
                'backup_file'   => $filename,
                'safety_backup' => $safetyBackup,
            ]);

            return back()->with('success', "✅ تمت استعادة النسخة ({$filename}) بنجاح. تم حفظ نسخة أمان تلقائية: {$safetyBackup}");
        } catch (\Exception $e) {
            Log::error('Internal database restore failed', [
                'user_id'     => $request->user()->id,
                'backup_file' => $filename,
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
            'backup_file.required' => 'يرجى اختيار ملف النسخة الاحتياطية (.sql).',
            'backup_file.file'     => 'الملف المرفوع غير صالح.',
        ]);

        if (!Hash::check($request->input('password'), $request->user()->password)) {
            return back()->withErrors(['password' => 'كلمة المرور غير صحيحة.']);
        }

        $uploadedFile = $request->file('backup_file');
        if (strtolower($uploadedFile->getClientOriginalExtension()) !== 'sql') {
            return back()->withErrors(['backup_file' => 'يجب أن يكون الملف بصيغة .sql فقط.']);
        }

        if (!File::exists($this->backupDirectory)) {
            File::makeDirectory($this->backupDirectory, 0755, true);
        }

        $saveCopy = $request->boolean('save_copy', false);
        $originalName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($uploadedFile->getClientOriginalName()));
        $storedName = $saveCopy
            ? 'external_' . date('Y-m-d_H-i-s') . '_' . $originalName
            : '.temp_restore_' . uniqid() . '.sql';

        $targetPath = $this->backupDirectory . '/' . $storedName;

        try {
            $uploadedFile->move($this->backupDirectory, $storedName);
            $safetyBackup = $backupService->restoreBackup($targetPath);

            Log::info('Database restored from external backup', [
                'user_id'       => $request->user()->id,
                'user_name'     => $request->user()->name,
                'original_file' => $uploadedFile->getClientOriginalName(),
                'saved_as'      => $saveCopy ? $storedName : null,
                'safety_backup' => $safetyBackup,
            ]);

            $msg = "✅ تمت استعادة النسخة الخارجية ({$uploadedFile->getClientOriginalName()}) بنجاح. تم حفظ نسخة أمان تلقائية: {$safetyBackup}";
            return back()->with('success', $msg);
        } catch (\Exception $e) {
            Log::error('External database restore failed', [
                'user_id'       => $request->user()->id,
                'original_file' => $uploadedFile->getClientOriginalName(),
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
