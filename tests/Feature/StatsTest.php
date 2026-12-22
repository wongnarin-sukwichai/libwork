<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\LeaveRecord;
use App\Models\LeaveType;
use App\Models\User;
use App\Support\ApiToken;
use App\Support\AttendanceService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class StatsTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $dept = Department::query()->first();
        $this->staff = User::factory()->staff()->create(['department_id' => $dept->id]);
        $this->member = User::factory()->create(['department_id' => $dept->id, 'start_date' => '2026-10-01', 'email' => 'm@test.th']);

        // พฤ. 19 พ.ย. 2569 มาสาย 11 นาที · ศ. 20 ลากิจ
        $this->travelTo(CarbonImmutable::parse('2026-11-19 08:41'));
        AttendanceService::punch($this->member, 'in', now(), 'kiosk');
        $this->travelTo(CarbonImmutable::parse('2026-11-19 16:33'));
        AttendanceService::punch($this->member, 'out', now(), 'kiosk');
        LeaveRecord::query()->create([
            'user_id' => $this->member->id, 'leave_type_id' => LeaveType::query()->where('code', 'personal')->value('id'),
            'start_date' => '2026-11-20', 'end_date' => '2026-11-20', 'days' => 1, 'fiscal_year' => 2570,
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00'));
        Cache::flush();
    }

    public function test_staff_sees_stats_page_with_fiscal_year_totals(): void
    {
        $this->actingAs($this->staff)->get('/staff/stats')
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('Staff/Stats')
                ->where('stats.fiscal_year', 2570)
                ->where('stats.from', '2026-10-01')
                ->where('stats.totals.late_count', 1)
                ->where('stats.totals.leave_days.personal', 1)
                ->where('stats.months.1.month', '2026-11')
                ->where('stats.months.1.late_count', 1)
                ->has('stats.today')
                ->has('stats.headcount.by_type')
                ->has('stats.departments.0.per_person'));
    }

    public function test_member_cannot_open_stats(): void
    {
        $this->actingAs($this->member)->get('/staff/stats')->assertForbidden();
    }

    public function test_api_requires_valid_token_and_returns_aggregates_only(): void
    {
        $this->getJson('/api/stats/summary')->assertUnauthorized();
        $this->getJson('/api/stats/summary', ['Authorization' => 'Bearer wrong'])->assertUnauthorized();

        $token = ApiToken::generate();
        $res = $this->getJson('/api/stats/summary', ['Authorization' => "Bearer {$token}"])
            ->assertOk()
            ->assertJsonPath('fiscal_year', 2570)
            ->assertJsonPath('totals.late_count', 1)
            ->assertJsonStructure(['generated_at', 'today', 'totals', 'months', 'departments', 'headcount' => ['total', 'by_type']])
            ->assertJsonMissingPath('headcount.by_department');

        // ไม่มีชื่อหรืออีเมลของบุคลากรหลุดออกไป
        $body = $res->getContent();
        $this->assertStringNotContainsString($this->member->first_name, $body);
        $this->assertStringNotContainsString('m@test.th', $body);
        $this->assertNotNull(ApiToken::info()['last_used_at']);

        // สร้างใหม่ = อันเก่าใช้ไม่ได้ · ยกเลิก = ใช้ไม่ได้
        $new = ApiToken::generate();
        $this->getJson('/api/stats/summary', ['Authorization' => "Bearer {$token}"])->assertUnauthorized();
        ApiToken::revoke();
        $this->getJson('/api/stats/summary', ['Authorization' => "Bearer {$new}"])->assertUnauthorized();
    }

    public function test_only_admin_manages_token_and_sees_it_once(): void
    {
        $this->actingAs($this->staff)->post('/admin/settings/api-token')->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->from('/admin/settings?tab=api')->post('/admin/settings/api-token')
            ->assertSessionHas('api_token');
        $this->assertTrue(ApiToken::info()['exists']);

        $this->actingAs($admin)->delete('/admin/settings/api-token');
        $this->assertFalse(ApiToken::info()['exists']);
    }

    public function test_new_member_password_defaults_to_kiosk_code(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/staff/members', [
            'first_name' => 'ใหม่', 'last_name' => 'ทดสอบ', 'email' => 'new@test.th', 'employee_code' => '6512',
            'role' => 'member', 'department_id' => Department::query()->value('id'),
        ])->assertSessionHasNoErrors();
        $this->post('/logout');

        $this->post('/login', ['email' => 'new@test.th', 'password' => '6512'])->assertRedirect('/me');
    }

    public function test_init_passwords_command_uses_kiosk_code_and_keeps_existing(): void
    {
        $a = User::factory()->create(['employee_code' => '7001', 'password' => null]);
        $b = User::factory()->create(['employee_code' => '7002', 'password' => 'kept-pass']);

        $this->artisan('libwork:init-passwords')->assertSuccessful();

        $this->assertTrue(Hash::check('7001', $a->fresh()->password));
        $this->assertTrue(Hash::check('kept-pass', $b->fresh()->password));
    }

    public function test_seeder_promotes_existing_admin_email_without_touching_password(): void
    {
        $u = User::query()->where('email', 'wongnarin.s@msu.ac.th')->first();
        $this->assertSame('admin', $u->role);

        $u->update(['password' => 'changed-pass', 'role' => 'member']);
        $this->seed(\Database\Seeders\AdminSeeder::class);
        $this->assertSame('admin', $u->fresh()->role);
        $this->assertTrue(Hash::check('changed-pass', $u->fresh()->password));
    }
}
