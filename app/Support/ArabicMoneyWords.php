<?php

namespace App\Support;

class ArabicMoneyWords
{
    private const ONES = [
        0 => '', 1 => 'واحد', 2 => 'اثنان', 3 => 'ثلاثة', 4 => 'أربعة',
        5 => 'خمسة', 6 => 'ستة', 7 => 'سبعة', 8 => 'ثمانية', 9 => 'تسعة',
        10 => 'عشرة', 11 => 'أحد عشر', 12 => 'اثنا عشر', 13 => 'ثلاثة عشر',
        14 => 'أربعة عشر', 15 => 'خمسة عشر', 16 => 'ستة عشر', 17 => 'سبعة عشر',
        18 => 'ثمانية عشر', 19 => 'تسعة عشر',
    ];

    private const TENS = [
        20 => 'عشرون', 30 => 'ثلاثون', 40 => 'أربعون', 50 => 'خمسون',
        60 => 'ستون', 70 => 'سبعون', 80 => 'ثمانون', 90 => 'تسعون',
    ];

    private const HUNDREDS = [
        100 => 'مئة', 200 => 'مئتان', 300 => 'ثلاثمئة', 400 => 'أربعمئة',
        500 => 'خمسمئة', 600 => 'ستمئة', 700 => 'سبعمئة', 800 => 'ثمانمئة',
        900 => 'تسعمئة',
    ];

    public static function toWords(float $amount, string $currencyName = 'ريال', string $subUnitName = 'فلس'): string
    {
        $amount = round(abs($amount), 2);
        $integerPart = (int) floor($amount);
        $fractionPart = (int) round(($amount - $integerPart) * 100);

        if ($integerPart === 0 && $fractionPart === 0) {
            return "صفر {$currencyName} فقط لا غير";
        }

        $parts = [];

        if ($integerPart > 0) {
            $intWords = self::convertInteger($integerPart);
            $parts[] = "{$intWords} {$currencyName}";
        }

        if ($fractionPart > 0) {
            $fracWords = self::convertInteger($fractionPart);
            $parts[] = "{$fracWords} {$subUnitName}";
        }

        return implode(' و', $parts) . ' فقط لا غير';
    }

    private static function convertInteger(int $number): string
    {
        if ($number === 0) {
            return 'صفر';
        }

        $segments = [];

        $billions = intdiv($number, 1_000_000_000);
        if ($billions > 0) {
            $segments[] = self::scaleWord($billions, 'مليار', 'ملياران', 'مليارات', 'مليار');
            $number %= 1_000_000_000;
        }

        $millions = intdiv($number, 1_000_000);
        if ($millions > 0) {
            $segments[] = self::scaleWord($millions, 'مليون', 'مليونان', 'ملايين', 'مليون');
            $number %= 1_000_000;
        }

        $thousands = intdiv($number, 1_000);
        if ($thousands > 0) {
            $segments[] = self::scaleWord($thousands, 'ألف', 'ألفان', 'آلاف', 'ألف');
            $number %= 1_000;
        }

        if ($number > 0) {
            $segments[] = self::convertBelowThousand($number);
        }

        return implode(' و', $segments);
    }

    private static function scaleWord(int $value, string $singular, string $dual, string $plural, string $accusative): string
    {
        if ($value === 1) {
            return $singular;
        }
        if ($value === 2) {
            return $dual;
        }
        $lastTwo = $value % 100;
        if ($lastTwo >= 3 && $lastTwo <= 10) {
            return self::convertBelowThousand($value) . ' ' . $plural;
        }

        return self::convertBelowThousand($value) . ' ' . $accusative;
    }

    private static function convertBelowThousand(int $number): string
    {
        $parts = [];

        if ($number >= 100) {
            $hundreds = intdiv($number, 100) * 100;
            $parts[] = self::HUNDREDS[$hundreds];
            $number %= 100;
        }

        if ($number > 0) {
            if ($number < 20) {
                $parts[] = self::ONES[$number];
            } else {
                $ones = $number % 10;
                $tens = $number - $ones;
                if ($ones > 0) {
                    $parts[] = self::ONES[$ones] . ' و' . self::TENS[$tens];
                } else {
                    $parts[] = self::TENS[$tens];
                }
            }
        }

        return implode(' و', $parts);
    }
}
