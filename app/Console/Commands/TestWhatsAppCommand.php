<?php

namespace App\Console\Commands;

use App\Services\WhatsAppService;
use Illuminate\Console\Command;

class TestWhatsAppCommand extends Command
{
    protected $signature = 'whatsapp:test
        {phone : رقم الهاتف المستلم (يمني محلي مثل 771234567 أو دولي)}
        {--template=hello_world : اسم القالب المعتمد في Meta}
        {--lang=en_US : رمز لغة القالب (مثل ar أو en_US)}
        {--message= : نص رسالة تجريبية (عند تمريره يُرسل كنص مباشر)}
        {--text : إجبار الإرسال كرسالة نصية مباشرة بدل القالب}';

    protected $description = 'اختبار اتصال وإرسال رسالة واتساب عبر المزوّد المفعّل (Meta Cloud API / UltraMsg / Log)';

    public function handle(WhatsAppService $whatsApp): int
    {
        $driver = $whatsApp->driver();
        $phone = (string) $this->argument('phone');
        $normalized = $whatsApp->normalizePhone($phone);

        $this->info("المزوّد الحالي (WHATSAPP_DRIVER): {$driver}");

        if ($normalized === null) {
            $this->error("رقم الهاتف غير صالح: {$phone}");
            return self::FAILURE;
        }

        $this->line("الرقم بعد التوحيد: {$normalized}");

        if (!$whatsApp->isConfigured()) {
            $this->error("إعدادات المزوّد ({$driver}) غير مكتملة في .env.");
            return self::FAILURE;
        }

        $message = (string) ($this->option('message') ?? '');
        $forceText = (bool) $this->option('text') || $message !== '';

        if ($forceText) {
            $text = $message !== '' ? $message : 'رسالة تجريبية من نظام مدارس القيم (Smart-School).';
            $result = $whatsApp->sendText($phone, $text);
        } else {
            $template = (string) $this->option('template');
            $lang = (string) $this->option('lang');
            $result = $whatsApp->sendTemplate($phone, $template, [], $lang);
        }

        if (!empty($result['success'])) {
            $this->info('تم الإرسال بنجاح.');
            $this->line('Message ID: ' . ($result['message_id'] ?? 'N/A'));
            return self::SUCCESS;
        }

        $this->error('فشل الإرسال: ' . ($result['error'] ?? 'Unknown error'));
        if (!empty($result['error_code'])) {
            $this->line('Error Code: ' . $result['error_code']);
        }

        return self::FAILURE;
    }
}
