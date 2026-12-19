<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class DatabaseBackupService
{
    /**
     * Create a new database backup.
     *
     * @param string $directory
     * @param string $prefix
     * @return string The generated filename
     * @throws \Exception
     */
    public function createBackup($directory = 'backups', $prefix = 'backup_')
    {
        $filename = $prefix . date('Y-m-d_H-i-s') . '.sql';
        $path = storage_path('app/' . $directory);

        if (!File::exists($path)) {
            File::makeDirectory($path, 0755, true);
        }

        $filePath = $path . '/' . $filename;
        $config = $this->getMysqlConfig();

        // Detect mysqldump path (support for Windows XAMPP and standard Linux environments)
        $mysqldumpPath = $this->resolveMysqlBinary('mysqldump');
        $cnfPath = $this->createTempDefaultsFile($config);

        try {
            $escapedDb = escapeshellarg($config['database']);
            // Use --no-tablespaces to avoid requiring PROCESS privilege, and --result-file so stderr never contaminates the .sql dump
            $command = "{$mysqldumpPath} --defaults-extra-file=\"{$cnfPath}\" --no-tablespaces --result-file=\"{$filePath}\" {$escapedDb} 2>&1";

            exec($command, $output, $returnVar);

            if ($returnVar !== 0) {
                if (File::exists($filePath)) {
                    File::delete($filePath);
                }
                throw new \Exception("فشلت عملية أخذ النسخة الاحتياطية. رمز الخطأ: {$returnVar}. التفاصيل: " . implode(' ', $output));
            }
        } finally {
            if (File::exists($cnfPath)) {
                File::delete($cnfPath);
            }
        }

        return $filename;
    }

    /**
     * Restore the database from a given .sql file path.
     *
     * Creates a pre-restore safety backup before executing the SQL dump.
     *
     * @param string $filePath
     * @return string The filename of the pre-restore safety backup
     * @throws \Exception
     */
    public function restoreBackup(string $filePath): string
    {
        if (!File::exists($filePath)) {
            throw new \Exception('ملف النسخة الاحتياطية غير موجود.');
        }

        if (File::size($filePath) === 0) {
            throw new \Exception('ملف النسخة الاحتياطية فارغ ولا يمكن استعادته.');
        }

        if (strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) !== 'sql') {
            throw new \Exception('صيغة الملف غير مدعومة. يجب أن يكون الملف بامتداد .sql');
        }

        $handle = @fopen($filePath, 'rb');
        if ($handle === false) {
            throw new \Exception('تعذر فتح ملف النسخة الاحتياطية للقراءة.');
        }
        $head = fread($handle, 4096);
        fclose($handle);

        if ($head === false || strpos($head, "\0") !== false) {
            throw new \Exception('ملف النسخة الاحتياطية غير صالح أو تالف.');
        }

        $config = $this->getMysqlConfig();

        // Create a pre-restore safety backup first
        $safetyBackup = $this->createBackup('backups', 'pre_restore_');

        $mysqlPath = $this->resolveMysqlBinary('mysql');
        $cnfPath = $this->createTempDefaultsFile($config);
        $sanitizedTempPath = $this->sanitizeDumpFile($filePath);
        $effectiveFilePath = $sanitizedTempPath ?? $filePath;

        $wasDown = app()->isDownForMaintenance();
        if (!$wasDown) {
            Artisan::call('down');
        }

        try {
            @set_time_limit(0);

            $escapedDb = escapeshellarg($config['database']);
            $command = "{$mysqlPath} --defaults-extra-file=\"{$cnfPath}\" --default-character-set=utf8mb4 {$escapedDb} < \"{$effectiveFilePath}\" 2>&1";

            exec($command, $output, $returnVar);

            if ($returnVar !== 0) {
                throw new \Exception("فشلت عملية استعادة قاعدة البيانات. رمز الخطأ: {$returnVar}. التفاصيل: " . implode(' ', $output));
            }
        } finally {
            if (File::exists($cnfPath)) {
                File::delete($cnfPath);
            }
            if ($sanitizedTempPath !== null && File::exists($sanitizedTempPath)) {
                File::delete($sanitizedTempPath);
            }
            if (!$wasDown && app()->isDownForMaintenance()) {
                Artisan::call('up');
            }
        }

        DB::reconnect();
        try {
            Artisan::call('cache:clear');
        } catch (\Throwable $e) {
            // Non-fatal if cache clear fails
        }

        return $safetyBackup;
    }

    /**
     * Read and validate the MySQL connection configuration.
     *
     * @return array{host: string, username: string, password: string, database: string, port: string}
     * @throws \Exception
     */
    private function getMysqlConfig(): array
    {
        $database = (string) config('database.connections.mysql.database', '');
        if ($database === '') {
            throw new \Exception('اسم قاعدة البيانات غير موجود في الإعدادات.');
        }

        return [
            'host'     => (string) config('database.connections.mysql.host', '127.0.0.1'),
            'username' => (string) config('database.connections.mysql.username', 'root'),
            'password' => (string) config('database.connections.mysql.password', ''),
            'database' => $database,
            'port'     => (string) config('database.connections.mysql.port', '3306'),
        ];
    }

    /**
     * Resolve the path to a MySQL CLI binary (mysql or mysqldump).
     */
    private function resolveMysqlBinary(string $binary): string
    {
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $xamppBinary = "C:\\xampp\\mysql\\bin\\{$binary}.exe";
            if (file_exists($xamppBinary)) {
                return "\"{$xamppBinary}\"";
            }
        }

        return $binary;
    }

    /**
     * Write a temporary MySQL defaults file so credentials stay off the command line.
     */
    private function createTempDefaultsFile(array $config): string
    {
        $dir = storage_path('app/backups');
        if (!File::exists($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $cnfPath = $dir . '/.mysql_cli_' . uniqid() . '.cnf';
        $escapeIni = fn (string $v): string => '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $v) . '"';

        $lines = [
            '[client]',
            'host=' . $escapeIni($config['host']),
            'port=' . $escapeIni($config['port']),
            'user=' . $escapeIni($config['username']),
        ];

        if ($config['password'] !== '') {
            $lines[] = 'password=' . $escapeIni($config['password']);
        }

        File::put($cnfPath, implode(PHP_EOL, $lines) . PHP_EOL);
        @chmod($cnfPath, 0600);

        return $cnfPath;
    }

    /**
     * Strip mysqldump CLI warning/error lines (e.g. password warning or tablespaces PROCESS error)
     * from older dumps into a temp file. Returns the temp file path if any lines were stripped, or null otherwise.
     */
    private function sanitizeDumpFile(string $filePath): ?string
    {
        $in = @fopen($filePath, 'rb');
        if ($in === false) {
            return null;
        }

        $tempPath = storage_path('app/backups/.sanitized_restore_' . uniqid() . '.sql');
        $out = @fopen($tempPath, 'wb');
        if ($out === false) {
            fclose($in);
            return null;
        }

        $stripped = false;
        while (($line = fgets($in)) !== false) {
            if (preg_match('/^mysqldump:\s*(?:\[Warning\]|Error:)/i', ltrim($line))) {
                $stripped = true;
                continue;
            }
            fwrite($out, $line);
        }

        fclose($in);
        fclose($out);

        if (!$stripped) {
            @unlink($tempPath);
            return null;
        }

        return $tempPath;
    }
}
