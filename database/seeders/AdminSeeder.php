<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * ผู้ดูแลระบบหลัก (ADMIN_EMAIL / ADMIN_PASSWORD ใน .env) · รันเดี่ยวได้: php artisan db:seed --class=AdminSeeder
 * ถ้ามีบัญชีอีเมลนี้อยู่แล้ว (เช่นนำเข้าจากระบบเดิมเป็น member) ยกเป็น admin
 * ตั้งรหัสเฉพาะเมื่อยังไม่มีรหัส (รันซ้ำไม่ทับรหัสที่เปลี่ยนเองแล้ว)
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
        if (blank($admin->password)) {
            $admin->password = env('ADMIN_PASSWORD', 'w123');
        }
        $admin->save();
    }
}
