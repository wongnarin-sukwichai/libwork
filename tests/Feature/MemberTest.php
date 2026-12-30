<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MemberTest extends TestCase
{
    use RefreshDatabase;

    private Department $a;

    private Department $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Department::query()->create(['name' => 'กลุ่ม A', 'sort_order' => 1]);
        $this->b = Department::query()->create(['name' => 'กลุ่ม B', 'sort_order' => 2]);
    }

    public function test_admin_adds_member_with_initial_department_history(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/staff/members', [
            'first_name' => 'ภาคิน', 'last_name' => 'ทดลอง', 'email' => 'Pakin@Test.th',
            'role' => 'member', 'department_id' => $this->a->id, 'start_date' => '2026-11-03',
            'end_date' => '2027-02-27', 'mobile_checkin' => false,
        ])->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'pakin@test.th')->firstOrFail();
        $this->assertSame($this->a->id, $user->department_id);
        $this->assertSame($this->a->id, $user->departmentIdOn('2026-11-03'));
    }

    public function test_only_admin_can_assign_roles(): void
    {
        $admin = User::factory()->admin()->create();
        $member = User::factory()->create(['department_id' => $this->a->id]);

        $this->actingAs($admin)->put("/staff/members/{$member->id}", [
            'first_name' => $member->first_name, 'last_name' => $member->last_name, 'role' => 'staff',
        ])->assertSessionHasNoErrors();

        $this->assertSame('staff', $member->fresh()->role);
    }

    public function test_admin_sets_and_resets_password_blank_keeps_old(): void
    {
        $admin = User::factory()->admin()->create();
        $member = User::factory()->create(['email' => 'pw@test.th', 'password' => 'first-pass', 'department_id' => $this->a->id]);
        $base = ['first_name' => $member->first_name, 'last_name' => $member->last_name, 'email' => 'pw@test.th', 'role' => 'member'];

        $this->actingAs($admin)->put("/staff/members/{$member->id}", [...$base, 'password' => ''])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('first-pass', $member->fresh()->password));

        $this->actingAs($admin)->put("/staff/members/{$member->id}", [...$base, 'password' => 'short'])->assertSessionHasErrors('password');

        $this->actingAs($admin)->put("/staff/members/{$member->id}", [...$base, 'password' => 'reset-pass-1'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('reset-pass-1', $member->fresh()->password));

        // ไม่มีอีเมล = ตั้งรหัสไม่ได้
        $this->actingAs($admin)->put("/staff/members/{$member->id}", [...$base, 'email' => '', 'password' => 'reset-pass-2'])->assertSessionHasErrors('password');
    }

    public function test_members_module_is_admin_only(): void
    {
        $staff = User::factory()->staff()->create();
        $other = User::factory()->create();

        $this->actingAs($staff)->get('/staff/members')->assertForbidden();
        $this->actingAs($staff)->post('/staff/members', ['first_name' => 'x', 'last_name' => 'y'])->assertForbidden();
        $this->actingAs($staff)->put("/staff/members/{$other->id}", ['first_name' => 'x', 'last_name' => 'y', 'role' => 'member'])->assertForbidden();
        $this->actingAs($staff)->post('/staff/members/move', ['user_ids' => [$other->id]])->assertForbidden();
    }

    public function test_sidebar_modules_by_role(): void
    {
        $modules = fn ($p) => collect($p->toArray()['props']['auth']['menu'])->pluck('module')->all();

        $this->actingAs(User::factory()->staff()->create())->get('/staff')
            ->assertInertia(fn ($p) => $this->assertSame(['หน้าหลัก'], $modules($p)) ?? $p);
        $this->actingAs(User::factory()->admin()->create())->get('/staff')
            ->assertInertia(fn ($p) => $this->assertSame(['หน้าหลัก', 'ระบบ'], $modules($p)) ?? $p);
    }

    public function test_move_keeps_old_department_for_dates_before_effective_date(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['department_id' => $this->a->id]);
        $user->departmentAssignments()->create(['department_id' => $this->a->id, 'effective_from' => '2025-01-01']);

        $this->actingAs($admin)->post('/staff/members/move', [
            'user_ids' => [$user->id], 'department_id' => $this->b->id, 'effective_from' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame($this->b->id, $user->department_id);
        $this->assertSame($this->a->id, $user->departmentIdOn(now()->subDay()));
        $this->assertSame($this->b->id, $user->departmentIdOn(now()));
    }

    public function test_future_move_does_not_change_current_department_yet(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['department_id' => $this->a->id]);
        $user->departmentAssignments()->create(['department_id' => $this->a->id, 'effective_from' => '2025-01-01']);

        $this->actingAs($admin)->post('/staff/members/move', [
            'user_ids' => [$user->id], 'department_id' => $this->b->id, 'effective_from' => now()->addWeek()->toDateString(),
        ]);

        $this->assertSame($this->a->id, $user->fresh()->department_id);
    }

    public function test_members_list_filters_by_search(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create(['first_name' => 'สมชาย', 'employee_code' => '6501']);
        User::factory()->create(['first_name' => 'อรุณี']);

        $this->actingAs($admin)->get('/staff/members?q=6501')->assertInertia(fn ($p) => $p
            ->component('Staff/Members/Index')
            ->has('members.data', 1)
            ->where('members.data.0.first_name', 'สมชาย'));
    }

    public function test_suspended_and_expired_members_are_in_a_separate_table(): void
    {
        $admin = User::factory()->admin()->create(['department_id' => $this->b->id]);
        $make = fn (string $name, array $extra = []) => User::factory()->create(['first_name' => $name, 'department_id' => $this->a->id, ...$extra]);
        $a = $make('A');
        $suspended = $make('B', ['is_active' => false]);
        $expired = $make('C', ['end_date' => now()->subDay()->toDateString()]);
        $lastDay = $make('D', ['end_date' => now()->toDateString()]);

        $props = fn (string $query = '') => $this->actingAs($admin)->get("/staff/members?department={$this->a->id}{$query}")->viewData('page')['props'];
        $ids = fn (array $p) => collect($p['members']['data'])->pluck('id')->all();

        $this->assertSame([$a->id, $lastDay->id], $ids($props()));
        $inactive = $props('&status=inactive');
        $this->assertSame([$suspended->id, $expired->id], $ids($inactive));
        $this->assertSame(2, $inactive['tabCounts']['inactive']);

        // เลื่อนลำดับข้ามคนที่อยู่อีกตาราง
        $this->actingAs($admin)->post("/staff/members/{$lastDay->id}/reorder", ['direction' => 'up']);
        $this->assertSame([$lastDay->id, $a->id], $ids($props()));

        $this->actingAs($admin)->post("/staff/members/{$suspended->id}/toggle");
        $this->assertContains($suspended->id, $ids($props()));
    }

    public function test_suspend_records_last_day_and_reports_keep_person_until_then(): void
    {
        $this->travelTo('2026-12-23 09:00'); // วันพุธ
        $admin = User::factory()->admin()->create();
        $m = User::factory()->create(['department_id' => $this->a->id, 'start_date' => '2026-12-01']);
        \App\Models\Attendance::query()->create(['user_id' => $m->id, 'work_date' => '2026-12-18', 'type' => 'normal', 'check_in_at' => '2026-12-18 08:30']);
        $url = "/staff/members/{$m->id}/toggle";

        $this->actingAs($admin)->post($url, ['end_date' => '2026-12-24'])->assertSessionHasErrors('end_date');
        $this->actingAs($admin)->post($url, ['end_date' => '2026-12-17'])->assertSessionHasErrors('end_date'); // มีลงเวลาหลังจากนั้น
        $this->assertTrue($m->fresh()->is_active);
        $this->actingAs($admin)->post($url, ['end_date' => '2026-12-21'])->assertSessionHasNoErrors();
        $m->refresh();
        $this->assertFalse($m->is_active);
        $this->assertSame('2026-12-21', $m->end_date->toDateString());

        // 21 ธ.ค. ไม่ได้ลงเวลา: ยังอยู่ในรายงาน · 22 ธ.ค. ไม่อยู่แล้ว
        $daily = fn (string $d) => collect(\App\Support\DailyReport::build($d)['groups'])->flatMap(fn ($g) => $g['rows'])->pluck('user_id');
        $this->assertTrue($daily('2026-12-21')->contains($m->id));
        $this->assertFalse($daily('2026-12-22')->contains($m->id));
        $day = fn (string $d) => \Carbon\CarbonImmutable::parse($d);
        $summary = \App\Support\SummaryReport::build($day('2026-12-21'), $day('2026-12-22'));
        $this->assertTrue(collect($summary['groups'])->flatMap(fn ($g) => $g['rows'])->pluck('user_id')->contains($m->id));
        $person = \App\Support\PersonReport::build($m, $day('2026-12-21'), $day('2026-12-23'));
        $this->assertSame(['2026-12-21'], array_column($person['rows'], 'date'));
        $this->assertSame(1, $person['stats']['workdays']);
        $absent = collect(\App\Support\MonthClose::anomalies('2026-12'))->where('user_id', $m->id)->where('kind', 'absent')->pluck('date');
        $this->assertTrue($absent->contains('2026-12-21'));
        $this->assertFalse($absent->contains('2026-12-22'));

        $this->actingAs($admin)->post($url)->assertSessionHasNoErrors();
        $this->assertTrue($m->fresh()->is_active);
        $this->assertNull($m->fresh()->end_date);
    }

    public function test_admin_deletes_only_suspended_members_with_their_data(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        $disk->put('attendance/mine.jpg', 'x');
        $disk->put('attendance/other.jpg', 'x');
        $admin = User::factory()->admin()->create();
        $m = User::factory()->create(['department_id' => $this->a->id]);
        $empty = User::factory()->create(['is_active' => false]);
        $other = User::factory()->create();
        foreach ([[$m, 'mine'], [$other, 'other']] as [$u, $file]) {
            \App\Models\Attendance::query()->create(['user_id' => $u->id, 'work_date' => '2026-12-18', 'type' => 'normal', 'check_in_at' => '2026-12-18 08:30', 'check_in_photo' => "attendance/{$file}.jpg"]);
            \App\Models\Punch::query()->create(['user_id' => $u->id, 'action' => 'in', 'punched_at' => now(), 'received_at' => now(), 'result' => 'ok', 'photo' => "attendance/{$file}.jpg"]);
        }

        $this->actingAs($admin)->delete("/staff/members/{$m->id}", ['confirm_name' => $m->full_name])->assertSessionHas('error');
        $this->assertModelExists($m);

        $m->update(['is_active' => false]);
        $this->actingAs(User::factory()->staff()->create())->delete("/staff/members/{$m->id}", ['confirm_name' => $m->full_name])->assertForbidden();
        $this->actingAs($admin)->delete("/staff/members/{$m->id}")->assertSessionHasErrors('confirm_name');
        $this->assertModelExists($m);

        $this->actingAs($admin)->delete("/staff/members/{$m->id}", ['confirm_name' => $m->full_name])->assertSessionHasNoErrors();
        $this->assertModelMissing($m);
        $this->assertSame([$other->id], \App\Models\Attendance::query()->pluck('user_id')->all());
        $this->assertSame([$other->id], \App\Models\Punch::query()->pluck('user_id')->all());
        $disk->assertMissing('attendance/mine.jpg');
        $disk->assertExists('attendance/other.jpg');

        // ไม่มีประวัติ: ไม่ต้องพิมพ์ชื่อ
        $this->actingAs($admin)->delete("/staff/members/{$empty->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($empty);
    }

    public function test_admin_reorders_people_and_reports_follow(): void
    {
        $admin = User::factory()->admin()->create(['department_id' => $this->b->id]);
        $type = fn (string $code) => \App\Models\EmploymentType::query()->updateOrCreate(['code' => $code], ['name' => $code, 'sort_order' => ['civil_servant' => 1, 'university_staff' => 2, 'housekeeper' => 5][$code]])->id;
        $make = fn (string $name, ?string $code) => User::factory()->create(['first_name' => $name, 'department_id' => $this->a->id, 'employment_type_id' => $code ? $type($code) : null]);
        $maid = $make('A', 'housekeeper');
        $none = $make('B', null);
        $staff = $make('C', 'university_staff');
        $civil = $make('D', 'civil_servant');

        $day = \Carbon\CarbonImmutable::parse('2026-12-21'); // วันจันทร์ วันทำการ
        $daily = fn () => collect(collect(\App\Support\DailyReport::build($day->toDateString())['groups'])->firstWhere('id', $this->a->id)['rows'])->pluck('user_id')->all();
        $summary = fn () => collect(collect(\App\Support\SummaryReport::build($day, $day)['groups'])->firstWhere('id', $this->a->id)['rows'])->pluck('user_id')->all();
        $list = fn () => collect($this->actingAs($admin)->get('/staff/members?department='.$this->a->id)->viewData('page')['props']['members']['data'])->pluck('id')->all();

        // ยังไม่จัด: ตามประเภทบุคลากร ไม่มีประเภทอยู่ท้าย
        $expected = [$civil->id, $staff->id, $maid->id, $none->id];
        $this->assertSame([$expected, $expected, $expected], [$daily(), $summary(), $list()]);

        $this->actingAs($admin)->post("/staff/members/{$staff->id}/reorder", ['direction' => 'up'])->assertSessionHasNoErrors();
        $expected = [$staff->id, $civil->id, $maid->id, $none->id];
        $this->assertSame([$expected, $expected, $expected], [$daily(), $summary(), $list()]);

        // ขอบกลุ่ม: ไม่เปลี่ยน
        $this->actingAs($admin)->post("/staff/members/{$staff->id}/reorder", ['direction' => 'up']);
        $this->assertSame($expected, $daily());

        // ย้ายกลุ่มแล้วล้างลำดับเดิม
        $staff->fresh()->moveToDepartment($this->b->id, now()->toDateString());
        $this->assertNull($staff->fresh()->sort_order);

        $this->actingAs(User::factory()->staff()->create())->post("/staff/members/{$maid->id}/reorder", ['direction' => 'up'])->assertForbidden();
    }
}
