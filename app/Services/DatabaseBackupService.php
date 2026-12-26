<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class DatabaseBackupService
{
    private const ENCRYPTION_MAGIC = 'SSBK1';
    private const ENCRYPTION_CIPHER = 'AES-256-CBC';
    private const IV_LENGTH = 16;
    private const HMAC_LENGTH = 32;

    /**
     * Check if a filename is a supported backup file (.sql, .sql.gz, .sql.gz.enc).
     */
    public function isSupportedBackupFilename(string $filename): bool
    {
        $base = basename($filename);
        if ($base === '' || $base !== $filename) {
            return false;
        }

        // Ignore hidden temp files like .temp_restore_*.sql
        if (str_starts_with($base, '.')) {
            return false;
        }

        return (bool) preg_match('/\.sql(\.gz(\.enc)?)?$/i', $base);
    }

    /**
     * Check if an uploaded/external filename has a supported backup extension.
     */
    public function isSupportedBackupExtension(string $filename): bool
    {
        return (bool) preg_match('/\.sql(\.gz(\.enc)?)?$/i', basename($filename));
    }

    /**
     * Extract metadata flags for a backup file.
     *
     * @return array{is_compressed: bool, is_encrypted: bool, type_label: string}
     */
    public function getFileMetadata(string $filePath): array
    {
        $lower = strtolower(basename($filePath));
        $isEncrypted = str_ends_with($lower, '.enc');
        $isCompressed = str_ends_with($lower, '.gz') || str_ends_with($lower, '.gz.enc');

        if ($isEncrypted && $isCompressed) {
            $typeLabel = 'مضغوط ومشفر';
        } elseif ($isEncrypted) {
            $typeLabel = 'مشفر';
        } elseif ($isCompressed) {
            $typeLabel = 'مضغوط';
        } else {
            $typeLabel = 'SQL خام';
        }

        return [
            'is_compressed' => $isCompressed,
            'is_encrypted' => $isEncrypted,
            'type_label' => $typeLabel,
        ];
    }

    /**
     * Load normalized backup settings from the settings table with safe defaults.
     *
     * @return array{
     *     backup_auto_enabled: bool,
     *     backup_compress: bool,
     *     backup_encrypt: bool,
     *     backup_retention_days: int,
     *     backup_min_keep: int,
     *     backup_offsite_enabled: bool,
     *     backup_offsite_disk: string,
     *     backup_last_run_at: ?string,
     *     backup_last_status: ?string,
     *     backup_last_error: ?string,
     * }
     */
    public function getBackupSettings(): array
    {
        try {
            $autoEnabled = (bool) Setting::get('backup_auto_enabled', true);
            $compress = (bool) Setting::get('backup_compress', true);
            $encrypt = (bool) Setting::get('backup_encrypt', false);
            $retentionDays = (int) Setting::get('backup_retention_days', 14);
            $minKeep = (int) Setting::get('backup_min_keep', 3);
            $offsiteEnabled = (bool) Setting::get('backup_offsite_enabled', (bool) env('BACKUP_OFFSITE_ENABLED', false));
            $offsiteDisk = (string) (Setting::get('backup_offsite_disk', env('BACKUP_OFFSITE_DISK', 's3')) ?: 's3');
            $lastRunAt = Setting::get('backup_last_run_at', null);
            $lastStatus = Setting::get('backup_last_status', null);
            $lastError = Setting::get('backup_last_error', null);
        } catch (\Throwable $e) {
            $autoEnabled = true;
            $compress = true;
            $encrypt = false;
            $retentionDays = 14;
            $minKeep = 3;
            $offsiteEnabled = false;
            $offsiteDisk = (string) env('BACKUP_OFFSITE_DISK', 's3');
            $lastRunAt = null;
            $lastStatus = null;
            $lastError = null;
        }

        return [
            'backup_auto_enabled' => $autoEnabled,
            'backup_compress' => $compress,
            'backup_encrypt' => $encrypt,
            'backup_retention_days' => max(1, min(365, $retentionDays)),
            'backup_min_keep' => max(1, min(50, $minKeep)),
            'backup_offsite_enabled' => $offsiteEnabled,
            'backup_offsite_disk' => $offsiteDisk,
            'backup_last_run_at' => $lastRunAt ?: null,
            'backup_last_status' => $lastStatus ?: null,
            'backup_last_error' => $lastError ?: null,
        ];
    }

    /**
     * Check whether the offsite cloud disk has credentials configured.
     */
    public function isOffsiteDiskConfigured(?string $disk = null): bool
    {
        $disk = $disk ?: $this->getBackupSettings()['backup_offsite_disk'];
        $diskConfig = config("filesystems.disks.{$disk}");

        if (!is_array($diskConfig)) {
            return false;
        }

        if (($diskConfig['driver'] ?? null) === 's3') {
            return !empty($diskConfig['bucket'])
                && !empty($diskConfig['key'])
                && !empty($diskConfig['secret']);
        }

        return !empty($diskConfig['root']);
    }

    /**
     * Create a new database backup with optional gzip compression and AES-256-CBC+HMAC encryption.
     *
     * @param string $directory
     * @param string $prefix
     * @param array{compress?: bool, encrypt?: bool} $options
     * @return string The generated filename
     * @throws \Exception
     */
    public function createBackup($directory = 'backups', $prefix = 'backup_', array $options = [])
    {
        $settings = $this->getBackupSettings();
        $compress = array_key_exists('compress', $options) ? (bool) $options['compress'] : $settings['backup_compress'];
        $encrypt = array_key_exists('encrypt', $options) ? (bool) $options['encrypt'] : $settings['backup_encrypt'];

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

        $finalPath = $filePath;

        try {
            if ($compress) {
                $gzPath = $finalPath . '.gz';
                $this->compressFile($finalPath, $gzPath);
                File::delete($finalPath);
                $finalPath = $gzPath;
                $filename .= '.gz';
            }

            if ($encrypt) {
                $encPath = $finalPath . '.enc';
                $this->encryptFile($finalPath, $encPath);
                File::delete($finalPath);
                $finalPath = $encPath;
                $filename .= '.enc';
            }
        } catch (\Throwable $e) {
            if (File::exists($filePath)) {
                File::delete($filePath);
            }
            if ($finalPath !== $filePath && File::exists($finalPath)) {
                File::delete($finalPath);
            }
            throw new \Exception('فشلت معالجة ملف النسخة الاحتياطية: ' . $e->getMessage(), 0, $e);
        }

        return $filename;
    }

    /**
     * Stream-compress a file into gzip format using 64KB chunks.
     */
    public function compressFile(string $sourcePath, string $destinationPath): void
    {
        if (!function_exists('gzopen')) {
            throw new \RuntimeException('إضافة zlib غير مفعّلة في PHP.');
        }

        $in = @fopen($sourcePath, 'rb');
        if ($in === false) {
            throw new \RuntimeException('تعذر فتح ملف المصدر للضغط.');
        }

        $out = @gzopen($destinationPath, 'wb9');
        if ($out === false) {
            fclose($in);
            throw new \RuntimeException('تعذر إنشاء الملف المضغوط.');
        }

        try {
            while (!feof($in)) {
                $chunk = fread($in, 65536);
                if ($chunk === false) {
                    throw new \RuntimeException('حدث خطأ أثناء قراءة الملف للضغط.');
                }
                if ($chunk !== '') {
                    gzwrite($out, $chunk);
                }
            }
        } finally {
            fclose($in);
            gzclose($out);
        }
    }

    /**
     * Stream-decompress a gzip file using 64KB chunks.
     */
    public function decompressFile(string $sourcePath, string $destinationPath): void
    {
        if (!function_exists('gzopen')) {
            throw new \RuntimeException('إضافة zlib غير مفعّلة في PHP.');
        }

        $in = @gzopen($sourcePath, 'rb');
        if ($in === false) {
            throw new \RuntimeException('تعذر فتح الملف المضغوط للقراءة.');
        }

        $out = @fopen($destinationPath, 'wb');
        if ($out === false) {
            gzclose($in);
            throw new \RuntimeException('تعذر إنشاء الملف بعد فك الضغط.');
        }

        try {
            while (!gzeof($in)) {
                $chunk = gzread($in, 65536);
                if ($chunk === false) {
                    throw new \RuntimeException('ملف النسخة الاحتياطية المضغوط تالف.');
                }
                if ($chunk !== '') {
                    fwrite($out, $chunk);
                }
            }
        } finally {
            gzclose($in);
            fclose($out);
        }
    }

    /**
     * Encrypt a file using AES-256-CBC with random IV and HMAC-SHA256 integrity tag.
     * Binary layout: "SSBK1" (5B) | IV (16B) | HMAC-SHA256 (32B) | ciphertext
     */
    public function encryptFile(string $sourcePath, string $destinationPath, ?string $rawKey = null): void
    {
        if (!function_exists('openssl_encrypt')) {
            throw new \RuntimeException('إضافة OpenSSL غير مفعّلة في PHP.');
        }

        $plaintext = @file_get_contents($sourcePath);
        if ($plaintext === false) {
            throw new \RuntimeException('تعذر قراءة ملف النسخة الاحتياطية للتشفير.');
        }

        $key = $this->deriveEncryptionKey($rawKey);
        $iv = random_bytes(self::IV_LENGTH);

        $ciphertext = openssl_encrypt($plaintext, self::ENCRYPTION_CIPHER, $key, OPENSSL_RAW_DATA, $iv);
        if ($ciphertext === false) {
            throw new \RuntimeException('فشل تشفير ملف النسخة الاحتياطية.');
        }

        $mac = hash_hmac('sha256', self::ENCRYPTION_MAGIC . $iv . $ciphertext, $key, true);
        $payload = self::ENCRYPTION_MAGIC . $iv . $mac . $ciphertext;

        if (@file_put_contents($destinationPath, $payload) === false) {
            throw new \RuntimeException('تعذر كتابة ملف النسخة الاحتياطية المشفرة.');
        }
    }

    /**
     * Verify HMAC integrity and decrypt an SSBK1 encrypted backup file.
     */
    public function decryptFile(string $sourcePath, string $destinationPath, ?string $rawKey = null): void
    {
        if (!function_exists('openssl_decrypt')) {
            throw new \RuntimeException('إضافة OpenSSL غير مفعّلة في PHP.');
        }

        $payload = @file_get_contents($sourcePath);
        $headerLength = strlen(self::ENCRYPTION_MAGIC) + self::IV_LENGTH + self::HMAC_LENGTH;

        if ($payload === false || strlen($payload) <= $headerLength) {
            throw new \RuntimeException('فشل التحقق من سلامة النسخة الاحتياطية المشفرة (الملف تالف أو المفتاح غير مطابق).');
        }

        $magic = substr($payload, 0, strlen(self::ENCRYPTION_MAGIC));
        if ($magic !== self::ENCRYPTION_MAGIC) {
            throw new \RuntimeException('فشل التحقق من سلامة النسخة الاحتياطية المشفرة (الملف تالف أو المفتاح غير مطابق).');
        }

        $iv = substr($payload, strlen(self::ENCRYPTION_MAGIC), self::IV_LENGTH);
        $mac = substr($payload, strlen(self::ENCRYPTION_MAGIC) + self::IV_LENGTH, self::HMAC_LENGTH);
        $ciphertext = substr($payload, $headerLength);

        $key = $this->deriveEncryptionKey($rawKey);
        $expectedMac = hash_hmac('sha256', $magic . $iv . $ciphertext, $key, true);

        if (!hash_equals($expectedMac, $mac)) {
            throw new \RuntimeException('فشل التحقق من سلامة النسخة الاحتياطية المشفرة (الملف تالف أو المفتاح غير مطابق).');
        }

        $plaintext = openssl_decrypt($ciphertext, self::ENCRYPTION_CIPHER, $key, OPENSSL_RAW_DATA, $iv);
        if ($plaintext === false) {
            throw new \RuntimeException('فشل التحقق من سلامة النسخة الاحتياطية المشفرة (الملف تالف أو المفتاح غير مطابق).');
        }

        if (@file_put_contents($destinationPath, $plaintext) === false) {
            throw new \RuntimeException('تعذر كتابة ملف النسخة الاحتياطية بعد فك التشفير.');
        }
    }

    /**
     * Restore the database from a given .sql, .sql.gz, or .sql.gz.enc file path.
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

        if (!$this->isSupportedBackupExtension($filePath)) {
            throw new \Exception('صيغة الملف غير مدعومة. الصيغ المدعومة: .sql، .sql.gz، .sql.gz.enc');
        }

        $lower = strtolower(basename($filePath));
        $isEncrypted = str_ends_with($lower, '.enc');
        $isCompressed = str_ends_with($lower, '.gz') || str_ends_with($lower, '.gz.enc');

        $tempFiles = [];
        $workingPath = $filePath;

        try {
            $dir = storage_path('app/backups');
            if (!File::exists($dir)) {
                File::makeDirectory($dir, 0755, true);
            }

            if ($isEncrypted) {
                $decryptedPath = $dir . '/.decrypted_restore_' . uniqid() . ($isCompressed ? '.sql.gz' : '.sql');
                $this->decryptFile($workingPath, $decryptedPath);
                $tempFiles[] = $decryptedPath;
                $workingPath = $decryptedPath;
            }

            if ($isCompressed) {
                $decompressedPath = $dir . '/.decompressed_restore_' . uniqid() . '.sql';
                $this->decompressFile($workingPath, $decompressedPath);
                $tempFiles[] = $decompressedPath;
                $workingPath = $decompressedPath;
            }

            $handle = @fopen($workingPath, 'rb');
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
            $tempFiles[] = $cnfPath;

            $sanitizedTempPath = $this->sanitizeDumpFile($workingPath);
            if ($sanitizedTempPath !== null) {
                $tempFiles[] = $sanitizedTempPath;
            }
            $effectiveFilePath = $sanitizedTempPath ?? $workingPath;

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
        } finally {
            foreach ($tempFiles as $tempFile) {
                if (File::exists($tempFile)) {
                    File::delete($tempFile);
                }
            }
        }
    }

    /**
     * Delete backup files older than $retentionDays while always preserving at least $minKeep newest backups.
     *
     * @return array{deleted: string[], kept: int, freed_bytes: int}
     */
    public function pruneOldBackups(int $retentionDays = 14, int $minKeep = 3, string $directory = 'backups'): array
    {
        $path = storage_path('app/' . $directory);
        if (!File::exists($path)) {
            return ['deleted' => [], 'kept' => 0, 'freed_bytes' => 0];
        }

        $files = array_values(array_filter(
            File::files($path),
            fn ($file) => $this->isSupportedBackupFilename($file->getFilename())
        ));

        // Sort newest first by modification time
        usort($files, fn ($a, $b) => $b->getMTime() <=> $a->getMTime());

        $cutoff = now()->subDays(max(1, $retentionDays))->getTimestamp();
        $minKeep = max(1, $minKeep);

        $deleted = [];
        $kept = 0;
        $freedBytes = 0;

        foreach ($files as $index => $file) {
            // Always protect the newest $minKeep backups regardless of age
            if ($index < $minKeep || $file->getMTime() >= $cutoff) {
                $kept++;
                continue;
            }

            $size = $file->getSize();
            $name = $file->getFilename();
            if (File::delete($file->getPathname())) {
                $deleted[] = $name;
                $freedBytes += $size;
            } else {
                $kept++;
            }
        }

        return [
            'deleted' => $deleted,
            'kept' => $kept,
            'freed_bytes' => $freedBytes,
        ];
    }

    /**
     * Upload a local backup file to the configured offsite disk (S3 / R2 / Backblaze / MinIO).
     */
    public function syncToOffsiteDisk(string $filename, string $directory = 'backups', ?string $disk = null): bool
    {
        $disk = $disk ?: $this->getBackupSettings()['backup_offsite_disk'];

        if (!$this->isOffsiteDiskConfigured($disk)) {
            throw new \RuntimeException("بيانات الاتصال بالسحابة ({$disk}) غير مهيأة في ملف .env (AWS_BUCKET / AWS_ACCESS_KEY_ID / AWS_SECRET_ACCESS_KEY).");
        }

        $safeName = basename($filename);
        $localPath = storage_path('app/' . $directory . '/' . $safeName);
        if (!File::exists($localPath)) {
            throw new \RuntimeException('ملف النسخة الاحتياطية المحلي غير موجود للرفع السحابي.');
        }

        $stream = @fopen($localPath, 'rb');
        if ($stream === false) {
            throw new \RuntimeException('تعذر فتح ملف النسخة الاحتياطية للرفع السحابي.');
        }

        try {
            $remotePath = 'smart-school-backups/' . $safeName;
            $uploaded = Storage::disk($disk)->put($remotePath, $stream);
            if (!$uploaded) {
                throw new \RuntimeException("فشل رفع النسخة الاحتياطية إلى القرص السحابي ({$disk}).");
            }
            return true;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * Remove old backup files from the offsite disk while preserving at least $minKeep newest files.
     */
    public function pruneOffsiteBackups(int $retentionDays = 14, int $minKeep = 3, ?string $disk = null): int
    {
        $disk = $disk ?: $this->getBackupSettings()['backup_offsite_disk'];
        if (!$this->isOffsiteDiskConfigured($disk)) {
            return 0;
        }

        $storage = Storage::disk($disk);
        $files = $storage->files('smart-school-backups');
        if (empty($files)) {
            return 0;
        }

        $items = [];
        foreach ($files as $remotePath) {
            if (!$this->isSupportedBackupExtension($remotePath)) {
                continue;
            }
            $items[] = [
                'path' => $remotePath,
                'last_modified' => $storage->lastModified($remotePath),
            ];
        }

        usort($items, fn ($a, $b) => $b['last_modified'] <=> $a['last_modified']);

        $cutoff = now()->subDays(max(1, $retentionDays))->getTimestamp();
        $minKeep = max(1, $minKeep);
        $deletedCount = 0;

        foreach ($items as $index => $item) {
            if ($index < $minKeep || $item['last_modified'] >= $cutoff) {
                continue;
            }
            if ($storage->delete($item['path'])) {
                $deletedCount++;
            }
        }

        return $deletedCount;
    }

    /**
     * Derive a 32-byte binary key from BACKUP_ENCRYPTION_KEY or APP_KEY.
     */
    private function deriveEncryptionKey(?string $rawKey = null): string
    {
        $secret = $rawKey;
        if ($secret === null || $secret === '') {
            $secret = config('app.backup_encryption_key') ?: env('BACKUP_ENCRYPTION_KEY') ?: config('app.key');
        }

        if (!$secret) {
            throw new \RuntimeException('مفتاح تشفير النسخ الاحتياطية غير متوفر (BACKUP_ENCRYPTION_KEY / APP_KEY).');
        }

        return hash('sha256', (string) $secret, true);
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
