<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * ทางลัดเข้าระบบสำหรับทดสอบบนเครื่องพัฒนาเท่านั้น (APP_ENV=local)
 * route ลงทะเบียนเฉพาะ local และ abort ซ้ำอีกชั้น — ลบไฟล์นี้ + route + ปุ่มใน PublicLayout ก่อนขึ้น host
 */
class DevLoginController extends Controller
{
    public function __invoke(Request $request, string $role): RedirectResponse
    {
        abort_unless(app()->isLocal(), 404);

        // member: เลือกคนที่มีข้อมูลลงเวลามากที่สุดใน 60 วัน จะได้เห็นหน้าที่มีข้อมูลจริง
        $user = $role === 'member'
            ? User::query()->where('role', 'member')->where('is_active', true)
                ->withCount(['attendances' => fn ($q) => $q->whereDate('work_date', '>=', now()->subDays(60))])
                ->orderByDesc('attendances_count')->orderBy('id')->first()
            : User::query()->where('role', $role)->where('is_active', true)->orderBy('id')->first();

        $user ??= User::query()->create([
                'first_name' => ['admin' => 'ผู้ดูแล', 'staff' => 'เจ้าหน้าที่', 'member' => 'บุคลากร'][$role],
                'last_name' => 'ทดสอบ',
                'email' => "{$role}@libwork.test",
                'role' => $role,
                'password' => 'password',
                'is_active' => true,
            ]);

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect($user->homePath())->with('success', "ทางลัดทดสอบ: เข้าสู่ระบบเป็น {$user->full_name} ({$role})");
    }
}
