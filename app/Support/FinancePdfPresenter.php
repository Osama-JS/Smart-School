<?php

namespace App\Support;

class FinancePdfPresenter
{
    public static function paymentMethodLabel(?string $method): string
    {
        if ($method === null || trim($method) === '') {
            return '—';
        }

        return match (strtolower(trim($method))) {
            'cash' => 'نقدي',
            'bank_transfer', 'transfer', 'bank' => 'تحويل بنكي',
            'pos', 'pos_card', 'card', 'mada' => 'بطاقة / نقطة بيع',
            'check', 'cheque' => 'شيك',
            'online', 'electronic' => 'دفع إلكتروني',
            'sponsor' => 'جهة مانحة',
            'internal_transfer' => 'تحويل داخلي',
            'credit_balance' => 'رصيد دائن',
            default => $method,
        };
    }

    public static function paymentDirectionLabel(?string $direction): string
    {
        if ($direction === null || trim($direction) === '') {
            return 'سند قبض';
        }

        return match (strtolower(trim($direction))) {
            'receipt', 'payment' => 'سند قبض',
            'refund' => 'سند استرداد',
            'credit_note' => 'إشعار دائن',
            default => $direction,
        };
    }

    public static function paymentDirectionBadge(?string $direction): string
    {
        return match (strtolower(trim((string) $direction))) {
            'receipt', 'payment' => 'badge-success',
            'refund' => 'badge-danger',
            'credit_note' => 'badge-info',
            default => 'badge-neutral',
        };
    }

    public static function paymentStatusLabel(?string $status): string
    {
        if ($status === null || trim($status) === '') {
            return '—';
        }

        return match (strtolower(trim($status))) {
            'posted', 'completed', 'approved' => 'مرحّل ومعتمد',
            'voided', 'cancelled' => 'ملغى',
            'pending' => 'قيد المراجعة',
            'draft' => 'مسودة',
            default => $status,
        };
    }

    public static function paymentStatusBadge(?string $status): string
    {
        return match (strtolower(trim((string) $status))) {
            'posted', 'completed', 'approved' => 'badge-success',
            'voided', 'cancelled' => 'badge-danger',
            'pending' => 'badge-warning',
            'draft' => 'badge-neutral',
            default => 'badge-neutral',
        };
    }

    public static function invoiceStatusLabel(?string $status): string
    {
        if ($status === null || trim($status) === '') {
            return '—';
        }

        return match (strtolower(trim($status))) {
            'paid' => 'مدفوعة بالكامل',
            'partial' => 'مدفوعة جزئياً',
            'unpaid', 'issued', 'posted', 'open' => 'مستحقة',
            'overdue' => 'متأخرة',
            'draft' => 'مسودة',
            'voided', 'cancelled' => 'ملغاة',
            'waived' => 'معفاة',
            default => $status,
        };
    }

    public static function invoiceStatusBadge(?string $status): string
    {
        return match (strtolower(trim((string) $status))) {
            'paid' => 'badge-success',
            'partial' => 'badge-warning',
            'unpaid', 'issued', 'posted', 'open' => 'badge-info',
            'overdue', 'voided', 'cancelled' => 'badge-danger',
            'draft', 'waived' => 'badge-neutral',
            default => 'badge-neutral',
        };
    }

    public static function installmentStatusLabel(?string $status): string
    {
        if ($status === null || trim($status) === '') {
            return '—';
        }

        return match (strtolower(trim($status))) {
            'paid' => 'مدفوع',
            'partial' => 'مدفوع جزئياً',
            'overdue' => 'متأخر',
            'pending', 'unpaid' => 'قيد السداد',
            'waived' => 'معفى',
            default => $status,
        };
    }

    public static function installmentStatusBadge(?string $status): string
    {
        return match (strtolower(trim((string) $status))) {
            'paid' => 'badge-success',
            'partial' => 'badge-warning',
            'overdue' => 'badge-danger',
            'pending', 'unpaid' => 'badge-info',
            'waived' => 'badge-neutral',
            default => 'badge-neutral',
        };
    }

    public static function entryTypeLabel(?string $type): string
    {
        if ($type === null || trim($type) === '') {
            return '—';
        }

        return match (strtolower(trim($type))) {
            'invoice' => 'فاتورة رسوم',
            'payment', 'receipt' => 'سند قبض',
            'discount' => 'خصم / منحة',
            'refund' => 'استرداد',
            'credit_note' => 'إشعار دائن',
            'void', 'reversal' => 'إلغاء / عكس',
            'carry_forward' => 'رصيد مرحّل',
            'adjustment', 'fee_adjustment' => 'تعديل رسوم',
            'transfer', 'transfer_in', 'transfer_out' => 'تحويل داخلي',
            default => $type,
        };
    }

    public static function entryTypeBadge(?string $type): string
    {
        return match (strtolower(trim((string) $type))) {
            'invoice', 'credit_note', 'transfer', 'transfer_in', 'transfer_out' => 'badge-info',
            'payment', 'receipt', 'discount' => 'badge-success',
            'refund', 'void', 'reversal' => 'badge-danger',
            'adjustment', 'fee_adjustment' => 'badge-warning',
            'carry_forward' => 'badge-neutral',
            default => 'badge-neutral',
        };
    }

    public static function transferStatusLabel(?string $status): string
    {
        if ($status === null || trim($status) === '') {
            return '—';
        }

        return match (strtolower(trim($status))) {
            'posted' => 'مرحّل ومعتمد',
            'reversed' => 'معكوس',
            'pending' => 'قيد المراجعة',
            default => $status,
        };
    }

    public static function transferStatusBadge(?string $status): string
    {
        return match (strtolower(trim((string) $status))) {
            'posted' => 'badge-success',
            'reversed' => 'badge-danger',
            'pending' => 'badge-warning',
            default => 'badge-neutral',
        };
    }

    public static function money(float|int|string|null $amount, ?string $currency = null, bool $dashIfZero = false): string
    {
        $val = (float) ($amount ?? 0);
        if ($dashIfZero && abs($val) < 0.0001) {
            return '—';
        }

        $formatted = number_format($val, 2);

        return ($currency !== null && $currency !== '')
            ? "{$formatted} {$currency}"
            : $formatted;
    }

    public static function resolveImagePath(?string $customStoragePath, array $fallbackPublicPaths = []): ?string
    {
        $candidates = [];

        if (!empty($customStoragePath)) {
            $trimmed = ltrim($customStoragePath, '/\\');
            $candidates[] = storage_path('app/public/' . $trimmed);
            $candidates[] = public_path('storage/' . $trimmed);
        }

        foreach ($fallbackPublicPaths as $relativePath) {
            $candidates[] = public_path(ltrim($relativePath, '/\\'));
        }

        foreach ($candidates as $fullPath) {
            if (is_file($fullPath) && is_readable($fullPath)) {
                return str_replace('\\', '/', $fullPath);
            }
        }

        return null;
    }

    public static function resolveImageUrl(?string $customStoragePath, array $fallbackPublicPaths = []): ?string
    {
        $candidates = [];

        if (!empty($customStoragePath)) {
            $trimmed = ltrim($customStoragePath, '/\\');
            $candidates[] = [
                'path' => storage_path('app/public/' . $trimmed),
                'url' => '/storage/' . str_replace('\\', '/', $trimmed),
            ];
            $candidates[] = [
                'path' => public_path('storage/' . $trimmed),
                'url' => '/storage/' . str_replace('\\', '/', $trimmed),
            ];
        }

        foreach ($fallbackPublicPaths as $relativePath) {
            $trimmed = ltrim($relativePath, '/\\');
            $candidates[] = [
                'path' => public_path($trimmed),
                'url' => '/' . str_replace('\\', '/', $trimmed),
            ];
        }

        foreach ($candidates as $candidate) {
            if (is_file($candidate['path']) && is_readable($candidate['path'])) {
                return str_replace('\\', '/', $candidate['path']);
            }
        }

        return null;
    }

    public static function resolveImageBase64(?string $customStoragePath, array $fallbackPublicPaths = []): ?string
    {
        $fullPath = self::resolveImagePath($customStoragePath, $fallbackPublicPaths);
        if ($fullPath === null) {
            return null;
        }

        $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'gif' => 'image/gif',
            default => 'image/png',
        };

        $contents = @file_get_contents($fullPath);
        if ($contents === false) {
            return null;
        }

        return 'data:' . $mime . ';base64,' . base64_encode($contents);
    }

    public static function resolveLogoSrc(array $design): ?string
    {
        return self::resolveImagePath(
            $design['logo'] ?? null,
            ['images/logo.png', 'images/school_logo.png']
        );
    }

    public static function resolveStampSrc(array $design): ?string
    {
        return self::resolveImagePath(
            $design['stamp_image'] ?? null,
            ['images/school_stamp.png']
        );
    }

    public static function resolveLogoBase64(array $design): ?string
    {
        return self::resolveImageBase64(
            $design['logo'] ?? null,
            ['images/logo.png', 'images/school_logo.png']
        );
    }

    public static function resolveStampBase64(array $design): ?string
    {
        return self::resolveImageBase64(
            $design['stamp_image'] ?? null,
            ['images/school_stamp.png']
        );
    }

    public static function localArabicFontFileUrl(): ?string
    {
        $fontPath = public_path('fonts/arabic.ttf');
        if (!is_file($fontPath)) {
            return null;
        }

        return 'file:///' . str_replace('\\', '/', $fontPath);
    }
}
