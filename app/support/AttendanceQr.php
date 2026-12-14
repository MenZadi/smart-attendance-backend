<?php

namespace App\Support;

class AttendanceQr
{
    public static function ttl(): int
    {
        return max(10, (int) config('attendance.qr_ttl'));
    }

    public static function slot(?int $time = null): int
    {
        return intdiv($time ?? time(), self::ttl());
    }

    public static function make(?int $slot = null): string
    {
        $slot ??= self::slot();
        $sig = substr(hash_hmac('sha256', 'absen|'.$slot, (string) config('app.key')), 0, 16);

        return $slot.'.'.$sig;
    }
    
    public static function valid(string $code): bool
    {
        if ($code === '') {
            return false;
        }

        foreach ([self::slot(), self::slot() - 1] as $slot) {
            if (hash_equals(self::make($slot), $code)) {
                return true;
            }
        }

        return false;
    }

    public static function secondsLeft(): int
    {
        return self::ttl() - (time() % self::ttl());
    }
}