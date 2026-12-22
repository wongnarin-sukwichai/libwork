<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Str;

/**
 * token ของ API สถิติ (ให้ระบบอื่น เช่น LibBoard ดึงไปแสดง) · admin สร้าง/เปลี่ยน/ยกเลิกเองที่ ตั้งค่า › API token
 * เก็บเฉพาะค่า hash (sha256) · ตัว token เห็นได้ครั้งเดียวตอนสร้าง · มีได้ทีละ 1 อัน (สร้างใหม่ = อันเก่าใช้ไม่ได้ทันที)
 */
class ApiToken
{
    public static function generate(): string
    {
        $plain = 'lw_'.Str::random(48);
        Setting::put('api.stats_token_hash', hash('sha256', $plain));
        Setting::put('api.stats_token_created_at', now()->toIso8601String());
        Setting::put('api.stats_token_last_used_at', null);

        return $plain;
    }

    public static function revoke(): void
    {
        Setting::put('api.stats_token_hash', null);
        Setting::put('api.stats_token_created_at', null);
        Setting::put('api.stats_token_last_used_at', null);
    }

    public static function check(?string $plain): bool
    {
        $hash = Setting::get('api.stats_token_hash');
        if (! $hash || ! $plain || ! hash_equals($hash, hash('sha256', $plain))) {
            return false;
        }

        // บันทึกเวลาใช้ล่าสุด ไม่เกินทุก 10 นาที (ไม่ให้ล้างแคชตั้งค่าทุกครั้งที่ถูกเรียก)
        $last = Setting::get('api.stats_token_last_used_at');
        if (! $last || now()->diffInMinutes($last, true) >= 10) {
            Setting::put('api.stats_token_last_used_at', now()->toIso8601String());
        }

        return true;
    }

    public static function info(): array
    {
        return [
            'exists' => (bool) Setting::get('api.stats_token_hash'),
            'created_at' => Setting::get('api.stats_token_created_at'),
            'last_used_at' => Setting::get('api.stats_token_last_used_at'),
        ];
    }
}
