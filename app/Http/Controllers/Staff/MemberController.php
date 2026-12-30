<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\EmploymentType;
use App\Models\Punch;
use App\Models\User;
use App\Support\AttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * จัดการสมาชิก (โมดูล "ระบบ"): route เปิดเฉพาะ admin · เงื่อนไข staff ด้านล่างเก็บไว้กันพลาดถ้าเปิดให้ staff อีก
 */
class MemberController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->only('q', 'role', 'department', 'status');

        // 2 ตาราง: ใช้งานอยู่ (ค่าเริ่มต้น) | ระงับ / พ้นสภาพ (status=inactive)
        $current = ($filters['status'] ?? null) !== 'inactive';

        $query = User::query()
            ->current($current)
            ->when($filters['q'] ?? null, function ($q, $term) {
                $q->where(fn ($w) => $w->where('first_name', 'like', "%{$term}%")
                    ->orWhere('last_name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('employee_code', 'like', "%{$term}%"));
            })
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->when($filters['department'] ?? null, fn ($q, $id) => $q->where('department_id', $id));

        // จำนวนคนในแต่ละกลุ่มงานตามตัวกรอง (ทุกหน้า) ใช้แสดงที่หัวกลุ่ม · key 0 = ไม่มีกลุ่มงาน
        $groupTotals = (clone $query)->selectRaw('coalesce(department_id, 0) as dept, count(*) as total')
            ->groupBy('dept')->pluck('total', 'dept');

        // คนแรก/คนสุดท้ายของแต่ละกลุ่ม (ทุกหน้า) ใช้ปิดปุ่มเลื่อนลำดับที่ขอบกลุ่ม
        $edges = User::query()->current($current)->ordered()->get(['id', 'department_id'])->groupBy(fn (User $u) => $u->department_id ?? 0);
        $firstIds = $edges->map(fn ($g) => $g->first()->id)->flip();
        $lastIds = $edges->map(fn ($g) => $g->last()->id)->flip();

        $members = $query
            ->with(['department:id,name', 'employmentType:id,name'])
            ->when(! $current, fn ($q) => $q->withCount(['attendances', 'allLeaveRecords']))
            // เรียงตามกลุ่มงานเหมือนหน้ารายวัน · ไม่มีกลุ่มงานอยู่ท้าย
            ->orderByRaw('users.department_id is null')
            ->orderBy(Department::select('sort_order')->whereColumn('departments.id', 'users.department_id'))
            ->orderBy('users.department_id')
            ->ordered()
            ->paginate(25)
            ->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id,
                'employee_code' => $u->employee_code,
                'prefix' => $u->prefix,
                'first_name' => $u->first_name,
                'last_name' => $u->last_name,
                'full_name' => $u->full_name,
                'email' => $u->email,
                'has_password' => filled($u->password),
                'role' => $u->role,
                'department_id' => $u->department_id,
                'department' => $u->department?->name,
                'employment_type_id' => $u->employment_type_id,
                'employment_type' => $u->employmentType?->name,
                'position' => $u->position,
                'is_first' => $firstIds->has($u->id),
                'is_last' => $lastIds->has($u->id),
                'start_date' => $u->start_date?->toDateString(),
                'end_date' => $u->end_date?->toDateString(),
                'mobile_checkin' => $u->mobile_checkin,
                'flex_time' => $u->flex_time,
                'is_active' => $u->is_active,
                'attendances_count' => $u->attendances_count ?? 0,
                'leaves_count' => $u->all_leave_records_count ?? 0,
                'is_expired' => (bool) $u->end_date?->endOfDay()->isPast(),
                'last_login_at' => $u->last_login_at?->toIso8601String(),
            ]);

        return Inertia::render('Staff/Members/Index', [
            'members' => $members,
            'groupTotals' => $groupTotals,
            'filters' => $filters,
            'counts' => User::query()->current($current)->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role'),
            'tabCounts' => ['current' => User::query()->current()->count(), 'inactive' => User::query()->current(false)->count()],
            'departments' => Department::query()->ordered()->get(['id', 'name', 'is_active']),
            'employmentTypes' => EmploymentType::query()->ordered()->where('is_active', true)->get(['id', 'name']),
            'canAssignRoles' => $request->user()->isAdmin(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $user = User::query()->create($data);

        if ($user->department_id) {
            $user->departmentAssignments()->create([
                'department_id' => $user->department_id,
                'effective_from' => $user->start_date?->toDateString() ?? now()->toDateString(),
                'created_by' => $request->user()->id,
                'note' => 'เพิ่มสมาชิก',
            ]);
        }

        return back()->with('success', "เพิ่ม {$user->full_name} แล้ว");
    }

    public function update(Request $request, User $member): RedirectResponse
    {
        $data = $this->validated($request, $member);
        // กลุ่มงานเปลี่ยนผ่าน "ย้ายกลุ่มงาน" เท่านั้น เพื่อเก็บวันที่มีผล
        unset($data['department_id']);
        $flexChanged = array_key_exists('flex_time', $data) && (bool) $data['flex_time'] !== $member->flex_time;
        $member->update($data);
        // เปลี่ยนเวลายืดหยุ่น: คำนวณชั่วโมงของเดือนนี้ใหม่ (งวดที่ปิดแล้วไม่แตะ)
        if ($flexChanged) {
            AttendanceService::recalculateRange($member->id, now()->startOfMonth()->toDateString(), now()->toDateString());
        }

        return back()->with('success', "บันทึกข้อมูล {$member->full_name} แล้ว");
    }

    public function toggle(Request $request, User $member): RedirectResponse
    {
        abort_if($member->is($request->user()), 422, 'ระงับบัญชีตัวเองไม่ได้');
        abort_if($member->isStaff() && ! $request->user()->isAdmin(), 403);

        $today = now()->toDateString();

        if (! $member->is_active) {
            // วันสิ้นสุดที่ผ่านมาแล้ว (หรือวันนี้) ต้องล้าง ไม่งั้นเปิดแล้วยังใช้งานไม่ได้
            $cleared = $member->end_date && $member->end_date->toDateString() <= $today;
            $member->update(['is_active' => true, ...($cleared ? ['end_date' => null] : [])]);

            return back()->with('success', "เปิดใช้งาน {$member->full_name} แล้ว".($cleared ? ' (ล้างวันสิ้นสุดเดิม)' : ''));
        }

        // ระงับ: เก็บวันทำงานวันสุดท้ายเป็นวันสิ้นสุด รายงานจึงแสดงครบถึงวันนั้น
        $data = $request->validate([
            'end_date' => ['nullable', 'date', 'before_or_equal:today', ...($member->start_date ? ['after_or_equal:'.$member->start_date->toDateString()] : [])],
        ], [
            'end_date.before_or_equal' => 'วันทำงานวันสุดท้ายต้องไม่เกินวันนี้ (ถ้ายังไม่ถึงวันออก ให้ใส่วันสิ้นสุดในหน้าแก้ไขแทน)',
            'end_date.after_or_equal' => 'วันทำงานวันสุดท้ายต้องไม่ก่อนวันเริ่มงาน',
        ]);
        $end = isset($data['end_date']) ? Carbon::parse($data['end_date'])->toDateString() : min($member->end_date?->toDateString() ?? $today, $today);
        $lastWork = $member->attendances()->whereDate('work_date', '>', $end)->max('work_date');
        if ($lastWork) {
            throw ValidationException::withMessages(['end_date' => 'มีการลงเวลาหลังวันนี้ ล่าสุด '.thai_date($lastWork).' กรุณาเลือกวันนั้นหรือหลังจากนั้น']);
        }
        $member->update(['is_active' => false, 'end_date' => $end]);

        return back()->with('success', "ระงับ {$member->full_name} แล้ว");
    }

    /** ลบถาวรพร้อมประวัติทั้งหมด: เฉพาะคนที่ถูกระงับแล้ว · มีประวัติต้องพิมพ์ชื่อยืนยัน */
    public function destroy(Request $request, User $member): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        abort_if($member->is($request->user()), 422, 'ลบบัญชีตัวเองไม่ได้');
        if ($member->is_active) {
            return back()->with('error', 'ลบได้เฉพาะคนที่ถูกระงับแล้ว');
        }

        $name = $member->full_name;
        $hasHistory = $member->attendances()->exists() || $member->allLeaveRecords()->exists();
        if ($hasHistory && trim((string) $request->input('confirm_name')) !== $name) {
            throw ValidationException::withMessages(['confirm_name' => 'ชื่อไม่ตรง กรุณาพิมพ์ชื่อให้ตรงกับที่แสดง']);
        }

        $files = DB::transaction(function () use ($member) {
            $punches = Punch::query()->where('user_id', $member->id);
            $files = $member->attendances()->get(['check_in_photo', 'check_out_photo'])
                ->flatMap(fn ($a) => [$a->check_in_photo, $a->check_out_photo])
                ->merge((clone $punches)->pluck('photo'))
                ->merge($member->allLeaveRecords()->pluck('attachment'))
                ->filter()->unique()->values()->all();
            $punches->delete(); // ตารางนี้ไม่ลบตามอัตโนมัติ
            DB::table('sessions')->where('user_id', $member->id)->delete();
            $member->delete(); // ลงเวลา วันลา ยอดสะสม และประวัติกลุ่มงานลบตาม (cascade)

            return $files;
        });
        Storage::disk('local')->delete($files);

        return back()->with('success', "ลบ {$name} ออกจากระบบแล้ว");
    }

    /** เลื่อนลำดับในกลุ่มงาน 1 ขั้น (มีผลกับหน้ารายวัน สรุปภาพรวม และ PDF/Excel) */
    public function reorder(Request $request, User $member): RedirectResponse
    {
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);

        DB::transaction(function () use ($member, $data) {
            $ids = User::query()->where('department_id', $member->department_id)->ordered()->lockForUpdate()->pluck('id')->all();
            // สลับกับคนถัดไปที่เห็นในตาราง (ข้ามคนที่ระงับ/พ้นสภาพ ซึ่งอยู่อีกตาราง)
            $visible = User::query()->where('department_id', $member->department_id)->current()->pluck('id')->flip();
            $from = array_search($member->id, $ids, true);
            $step = $data['direction'] === 'up' ? -1 : 1;
            $to = $from + $step;
            while (isset($ids[$to]) && ! $visible->has($ids[$to])) {
                $to += $step;
            }
            if (! isset($ids[$to])) {
                return;
            }
            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            foreach ($ids as $i => $id) {
                User::query()->whereKey($id)->update(['sort_order' => $i + 1]);
            }
        });

        return back();
    }

    /** ย้ายกลุ่มงานพร้อมวันที่มีผล (รองรับหลายคนพร้อมกัน) */
    public function move(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'exists:users,id'],
            'department_id' => ['required', 'exists:departments,id'],
            'effective_from' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $users = User::query()->whereIn('id', $data['user_ids'])->get();
        foreach ($users as $user) {
            $user->moveToDepartment($data['department_id'], $data['effective_from'], $request->user()->id, $data['note'] ?? null);
        }

        $dept = Department::query()->find($data['department_id'])->name;

        return back()->with('success', "ย้าย {$users->count()} คนไป {$dept} แล้ว");
    }

    public function history(User $member): \Illuminate\Http\JsonResponse
    {
        return response()->json($member->departmentAssignments()->with(['department:id,name', 'creator:id,first_name,last_name'])->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'department' => $a->department?->name,
                'effective_from' => $a->effective_from->toDateString(),
                'note' => $a->note,
                'by' => $a->creator?->full_name,
            ]));
    }

    private function validated(Request $request, ?User $member = null): array
    {
        $isAdmin = $request->user()->isAdmin();

        $data = $request->validate([
            'employee_code' => ['nullable', 'string', 'max:20', Rule::unique('users')->ignore($member)],
            'prefix' => ['nullable', 'string', 'max:30'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:191', Rule::unique('users')->ignore($member)],
            'role' => ['required', Rule::in(User::ROLES)],
            'employment_type_id' => ['nullable', 'exists:employment_types,id'],
            'department_id' => [$member ? 'nullable' : 'required', 'exists:departments,id'],
            'position' => ['nullable', 'string', 'max:150'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'mobile_checkin' => ['boolean'],
            'flex_time' => ['boolean'],
            // admin ตั้ง/รีเซ็ตรหัสผ่านให้ (เว้นว่าง = ไม่เปลี่ยน) · ต้องมีอีเมลจึงจะ login ได้
            'password' => ['nullable', 'string', 'min:8'],
        ], [
            'password.min' => 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร',
        ]);

        $data['email'] = isset($data['email']) ? strtolower($data['email']) : null;
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
            // สมาชิกใหม่: รหัสผ่านตั้งต้น = รหัสลงเวลา (ผู้ใช้เปลี่ยนเองภายหลัง)
            if (! $member && filled($data['employee_code'] ?? null)) {
                $data['password'] = $data['employee_code'];
            }
        } elseif (! $data['email']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['password' => 'ต้องกรอกอีเมลก่อน จึงจะตั้งรหัสผ่านได้']);
        }

        // staff กำหนดได้แค่ member และแก้ข้อมูล admin/staff คนอื่นไม่ได้
        if (! $isAdmin) {
            abort_if($member && $member->isStaff() && ! $member->is($request->user()), 403);
            $data['role'] = $member?->role ?? 'member';
        }

        return $data;
    }
}
