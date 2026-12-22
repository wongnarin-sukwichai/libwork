<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ลิงก์เอกสารประกอบใบลา (เช่น Google Drive) แทนหรือเพิ่มจากไฟล์แนบ กรณีไม่สะดวกอัปโหลด
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_records', function (Blueprint $table) {
            $table->string('attachment_url', 500)->nullable()->after('attachment');
        });
    }

    public function down(): void
    {
        Schema::table('leave_records', function (Blueprint $table) {
            $table->dropColumn('attachment_url');
        });
    }
};
