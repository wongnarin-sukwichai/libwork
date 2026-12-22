<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * ผู้ดูแลระบบหลัก (ADMIN_EMAIL / ADMIN_PASSWORD ใน .env) · รันเดี่ยวได้: php artisan db:seed --class=AdminSeeder
 * ถ้ามีบัญชีอีเมลนี้อยู่แล้ว (เช่นนำเข้าจากระบบเดิมเป็น member) ยกเป็น admin
 * ตั้งรหัสเฉพาะเมื่อยังไม่มีรหัส (รันซ้ำไม่ทับรหัสที่เปลี่ยนเองแล้ว) · ไม่มี ADMIN_PASSWORD = สุ่มรหัสแล้วแสดงบนจอ
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = strtolower((string) env('ADMIN_EMAIL', 'wongnarin.s@msu.ac.th'));
        $admin = User::query()->firstOrNew(['email' => $email]);
        if (! $admin->exists) {
            $admin->fill([
                'first_name' => 'Wongnarin',
                'last_name' => 'S.',
                'department_id' => Department::query()->ordered()->value('id'),
            ]);
        }
        $admin->role = 'admin';
        $admin->is_active = true;
        $generated = null;
        if (blank($admin->password)) {
            // ไม่มีค่าตั้งต้นในโค้ด: ไม่ตั้ง ADMIN_PASSWORD ใน .env = สุ่มรหัสแล้วแสดงครั้งเดียว
            $password = (string) env('ADMIN_PASSWORD', '');
            if ($password === '') {
                $password = $generated = Str::password(16, symbols: false);
            }
            $admin->password = $password;
        }
        $admin->save();

        if ($generated !== null) {
            $this->command?->warn("รหัสผ่าน admin ({$email}): {$generated}  ← จดไว้ แสดงครั้งเดียว แล้วเปลี่ยนหลัง login");
        }
    }
}
