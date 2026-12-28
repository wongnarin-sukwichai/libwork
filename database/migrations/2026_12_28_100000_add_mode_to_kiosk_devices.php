<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// เครื่องนี้ใช้ลงเวลาแบบใด: normal = เวลาปกติ, ot = OT, both = ทั้งสองแบบ (เครื่องเดิมเป็น both ใช้งานได้เหมือนเดิม)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kiosk_devices', function (Blueprint $table) {
            $table->string('mode', 10)->default('both')->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('kiosk_devices', function (Blueprint $table) {
            $table->dropColumn('mode');
        });
    }
};
