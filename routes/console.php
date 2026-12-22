<?php

use App\Support\FiscalYear;
use App\Support\LeaveService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// ร่างยอดวันลาของปีงบ (สิทธิ์ + ยกมา) ให้ HR ตรวจที่หน้า "สะสมวันลา" · ไม่ทับค่าที่ HR แก้หรือยืนยันแล้ว
Artisan::command('libwork:draft-fiscal-year {fy? : ปีงบประมาณ พ.ศ. (ค่าเริ่มต้น = ปีงบปัจจุบัน)}', function () {
    $fy = (int) ($this->argument('fy') ?: FiscalYear::current());
    $count = LeaveService::draftYear($fy);
    $this->info("ร่างยอดปีงบ {$fy} แล้ว {$count} รายการ");
})->purpose('ร่างยอดวันลาปีงบประมาณ');

// รหัสผ่านตั้งต้น = รหัสลงเวลา (kiosk) ของแต่ละคน · ทำเฉพาะคนที่ยังไม่มีรหัสผ่าน (ไม่ทับรหัสที่เปลี่ยนแล้ว)
// admin แจ้งให้ผู้ใช้เข้าไปเปลี่ยนเอง (ไอคอนกุญแจท้าย sidebar)
Artisan::command('libwork:init-passwords', function () {
    $users = \App\Models\User::query()->whereNull('password')->whereNotNull('employee_code')->where('employee_code', '!=', '')->get();
    foreach ($users as $u) {
        $u->update(['password' => $u->employee_code]);
    }
    $this->info("ตั้งรหัสผ่านตั้งต้น (= รหัสลงเวลา) ให้ {$users->count()} คน");

    $noEmail = $users->whereNull('email')->count();
    $noCode = \App\Models\User::query()->whereNull('password')->count();
    if ($noEmail) {
        $this->warn("ในนี้ {$noEmail} คนยังไม่มีอีเมล จึงยังเข้าสู่ระบบไม่ได้ (ต้องกรอกอีเมลในหน้าสมาชิก)");
    }
    if ($noCode) {
        $this->warn("อีก {$noCode} คนไม่มีรหัสลงเวลา ยังไม่มีรหัสผ่าน (admin ตั้งให้ในหน้าสมาชิก)");
    }
})->purpose('ตั้งรหัสผ่านตั้งต้นเป็นรหัสลงเวลา');

// ทุกวันที่ 1 ต.ค. (ต้องตั้ง cron เรียก `php artisan schedule:run` ทุกนาทีบนเซิร์ฟเวอร์)
Schedule::command('libwork:draft-fiscal-year')->yearlyOn(10, 1, '00:30');
