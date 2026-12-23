<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_home_and_login_pages_render(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn ($p) => $p->component('Home'));
        $this->get('/login')->assertOk()->assertInertia(fn ($p) => $p->component('Home')->where('openLogin', true));
    }

    public function test_google_login_routes_are_gone(): void
    {
        $this->get('/auth/google/redirect')->assertNotFound();
    }

    public function test_wrong_password_and_user_without_password_cannot_login(): void
    {
        User::factory()->create(['email' => 'a@test.th', 'password' => 'secret']);
        User::factory()->create(['email' => 'nopass@test.th', 'password' => null]);

        $this->post('/login', ['email' => 'a@test.th', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'nopass@test.th', 'password' => ''])->assertSessionHasErrors();
        $this->assertGuest();
    }

    public function test_user_changes_own_password(): void
    {
        $user = User::factory()->create(['email' => 'me@test.th', 'password' => 'old-secret']);

        $this->actingAs($user)->put('/me/password', [
            'current_password' => 'wrong', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($user)->put('/me/password', [
            'current_password' => 'old-secret', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1',
        ])->assertSessionHasNoErrors();

        $this->post('/logout');
        $this->post('/login', ['email' => 'me@test.th', 'password' => 'new-secret-1'])->assertRedirect('/me');
    }

    public function test_password_login_sends_each_role_to_its_home(): void
    {
        User::factory()->create(['email' => 'member@test.th', 'password' => 'secret', 'first_name' => 'สมใจ']);
        User::factory()->staff()->create(['email' => 'hr@test.th', 'password' => 'secret']);

        $this->post('/login', ['email' => 'MEMBER@test.th', 'password' => 'secret'])
            ->assertRedirect('/me')
            ->assertSessionHas('success', 'เข้าสู่ระบบแล้ว ยินดีต้อนรับคุณสมใจ');
        $this->post('/logout');
        $this->post('/login', ['email' => 'hr@test.th', 'password' => 'secret'])->assertRedirect('/staff');
    }

    public function test_suspended_user_cannot_login_and_is_signed_out(): void
    {
        $user = User::factory()->create(['email' => 'off@test.th', 'password' => 'secret', 'is_active' => false]);

        $this->post('/login', ['email' => 'off@test.th', 'password' => 'secret'])->assertSessionHasErrors('email');

        $this->actingAs($user)->get('/me')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_intern_past_end_date_is_signed_out(): void
    {
        $intern = User::factory()->create(['end_date' => now()->subDay()->toDateString()]);

        $this->actingAs($intern)->get('/me')->assertRedirect('/login');
    }

    public function test_roles_guard_staff_and_admin_areas(): void
    {
        $member = User::factory()->create();
        $staff = User::factory()->staff()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($member)->get('/staff')->assertForbidden();
        $this->actingAs($staff)->get('/staff')->assertOk();
        $this->actingAs($staff)->get('/admin/settings')->assertForbidden();
        $this->actingAs($admin)->get('/admin/settings')->assertOk();
    }

    public function test_manuals_staff_book_for_staff_admin_book_for_admin_only(): void
    {
        $staff = User::factory()->staff()->create();
        $this->actingAs($staff)->get('/staff/manual')
            ->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/Manual')->where('book', 'staff')->has('books', 1)
                ->where('sections.0.id', 'sec-1')
                ->where('tasks.0.target', 'sec-2')
                ->where('sections.1.html', fn ($html) => str_contains($html, '<figure class="shot">') && str_contains($html, 'class="callout callout-tip"') && str_contains($html, '<details class="more">')));
        $this->actingAs($staff)->get('/staff/manual?book=admin')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/staff/manual')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())->get('/staff/manual?book=admin')
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('book', 'admin')->has('books', 2));
    }

    public function test_menu_hides_settings_from_staff(): void
    {
        $staff = User::factory()->staff()->create();

        $this->actingAs($staff)->get('/staff')->assertInertia(fn ($p) => $p
            ->where('auth.menu', fn ($menu) => collect($menu)->doesntContain('href', '/admin/settings')));
    }
}
