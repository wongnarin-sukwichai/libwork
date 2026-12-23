<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\CalendarController;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class LoginController extends Controller
{
    /** /login = หน้าแรกสาธารณะที่เปิด modal เข้าสู่ระบบไว้ */
    public function show(CalendarController $calendar): Response
    {
        return $calendar->home(openLogin: true);
    }

    /**
     * login ด้วยอีเมล + รหัสผ่านในฐานข้อมูล (วิธีเดียว · ระบบใช้ผ่าน http://IP:port จึงใช้ Google ไม่ได้)
     * รหัสผ่าน admin ตั้งให้ในหน้าสมาชิก และผู้ใช้เปลี่ยนเองได้
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = 'login:'.strtolower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'พยายามเข้าสู่ระบบบ่อยเกินไป กรุณารอสักครู่']);
        }

        $ok = Auth::attempt(['email' => strtolower($data['email']), 'password' => $data['password'], 'is_active' => true], true);
        if (! $ok) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'อีเมลหรือรหัสผ่านไม่ถูกต้อง']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        /** @var User $user */
        $user = Auth::user();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended($user->homePath())
            ->with('success', 'เข้าสู่ระบบแล้ว ยินดีต้อนรับคุณ'.$user->first_name);
    }

    /** ผู้ใช้เปลี่ยนรหัสผ่านของตัวเอง (ต้องใส่รหัสเดิม) */
    public function changePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'current_password.current_password' => 'รหัสผ่านเดิมไม่ถูกต้อง',
            'password.min' => 'รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร',
            'password.confirmed' => 'ยืนยันรหัสผ่านใหม่ไม่ตรงกัน',
            'password.different' => 'รหัสผ่านใหม่ต้องไม่ซ้ำรหัสเดิม',
        ]);

        $request->user()->update(['password' => $data['password']]);

        return back()->with('success', 'เปลี่ยนรหัสผ่านแล้ว');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
