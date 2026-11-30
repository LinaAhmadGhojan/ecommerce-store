<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * D1.1 — لوحة الإدارة محمية: الزائر يُحوَّل لصفحة الدخول، وغير المدير يُرفض، والمدير يدخل.
 */
class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function userWithRole(string $role, array $extra = []): User
    {
        return User::create(array_merge([
            'name' => ucfirst($role) . ' User',
            'email' => $role . '@wasla.test',
            'password' => Hash::make('secret-pass'),
            'role_id' => Role::where('name', $role)->value('id'),
            'is_active' => true,
        ], $extra));
    }

    /** @return array<string, array{0: string}> */
    public static function protectedAdminUrls(): array
    {
        return [
            'dashboard' => ['/admin'],
            'orders' => ['/admin/orders'],
            'users' => ['/admin/users'],
            'settings' => ['/admin/settings'],
            'notifications poll' => ['/admin/notifications/poll'],
            'catch-all section' => ['/admin/anything'],
        ];
    }

    /** @dataProvider protectedAdminUrls */
    public function test_guest_is_redirected_to_admin_login(string $url): void
    {
        $this->get($url)->assertRedirect(route('admin.login'));
    }

    public function test_guest_cannot_post_admin_actions(): void
    {
        $this->post('/admin/customers/1/add-credit', ['amount' => 1000])
            ->assertRedirect(route('admin.login'));
    }

    public function test_guest_json_request_gets_401(): void
    {
        $this->getJson('/admin/notifications/poll')->assertUnauthorized();
    }

    /** @dataProvider nonAdminRoles */
    public function test_non_admin_user_is_logged_out_and_sent_to_login(string $role): void
    {
        $user = $this->userWithRole($role);

        $this->actingAs($user)->get('/admin')
            ->assertRedirect(route('admin.login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    /** @return array<string, array{0: string}> */
    public static function nonAdminRoles(): array
    {
        return [['customer'], ['seller'], ['driver']];
    }

    public function test_admin_can_open_dashboard(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->get('/admin')
            ->assertOk();
    }

    public function test_inactive_admin_is_rejected(): void
    {
        $this->actingAs($this->userWithRole('admin', ['is_active' => false]))
            ->get('/admin')
            ->assertRedirect(route('admin.login'));

        $this->assertGuest();
    }

    public function test_login_page_renders(): void
    {
        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee('لوحة إدارة وصلة');
    }

    public function test_admin_can_log_in_and_out(): void
    {
        $admin = $this->userWithRole('admin');

        $this->post(route('admin.login.submit'), [
            'email' => $admin->email,
            'password' => 'secret-pass',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }

    public function test_wrong_password_is_rejected(): void
    {
        $admin = $this->userWithRole('admin');

        $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => $admin->email,
            'password' => 'wrong',
        ])->assertRedirect(route('admin.login'))->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_customer_credentials_cannot_log_into_admin(): void
    {
        $customer = $this->userWithRole('customer');

        $this->from(route('admin.login'))->post(route('admin.login.submit'), [
            'email' => $customer->email,
            'password' => 'secret-pass',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        $admin = $this->userWithRole('admin');

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('admin.login.submit'), ['email' => $admin->email, 'password' => 'wrong']);
        }

        $this->post(route('admin.login.submit'), ['email' => $admin->email, 'password' => 'wrong'])
            ->assertStatus(429);
    }
}
