<?php

namespace App\Console\Commands;

use App\Services\SmsService;
use Illuminate\Console\Command;

class TestSmsCommand extends Command
{
    protected $signature = 'sms:test
        {phone : رقم الهاتف المستلم (يمني محلي مثل 771234567 أو دولي)}
        {--message= : نص رسالة SMS التجريبية}';

    protected $description = 'اختبار بوابة SMS المفعّلة (Android Gateway / Traccar / Generic HTTP / Log)';

    public function handle(SmsService $sms): int
    {
        $driver = $sms->driver();
        $phone = (string) $this->argument('phone');
        $normalized = $sms->normalizePhone($phone);
        $message = trim((string) ($this->option('message') ?? '')) ?: 'رسالة SMS تجريبية من نظام مدارس القيم (Smart-School).';
        $stats = $sms->calculateSegments($message);

        $this->info("المزوّد الحالي (SMS_DRIVER): {$driver}");

        if ($normalized === null) {
            $this->error("رقم الهاتف غير صالح: {$phone}");
            return self::FAILURE;
        }

        $this->line("الرقم بعد التوحيد: {$normalized}");
        $this->line("عدد الحروف: {$stats['length']} | الأجزاء: {$stats['segments']} ({$stats['encoding']})");
        $this->line('الاستهلاك اليومي قبل الإرسال: ' . $sms->dailyUsage() . ' / ' . ($sms->dailyLimit() ?: '∞'));

        if (!$sms->isConfigured()) {
            $this->error("إعدادات المزوّد ({$driver}) غير مكتملة.");
            return self::FAILURE;
        }

        $result = $sms->send($phone, $message);

        if (!empty($result['success'])) {
            $this->info('تم الإرسال بنجاح.');
            $this->line('Message ID: ' . ($result['message_id'] ?? 'N/A'));
            $this->line('الاستهلاك اليومي بعد الإرسال: ' . $sms->dailyUsage() . ' / ' . ($sms->dailyLimit() ?: '∞'));
            return self::SUCCESS;
        }

        $this->error('فشل الإرسال: ' . ($result['error'] ?? 'Unknown error'));
        return self::FAILURE;
    }
}
