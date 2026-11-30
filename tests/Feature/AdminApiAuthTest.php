<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * D1.3 + D1.4 — صلاحيات اللوحة ودخول /api/v1/admin، وإغلاق /api/users المفتوح.
 */
class AdminApiAuthTest extends TestCase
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
            'name' => ucfirst($role).' User',
            'email' => $role.'@wasla.test',
            'password' => Hash::make('secret-pass'),
            'role_id' => Role::where('name', $role)->value('id'),
            'is_active' => true,
        ], $extra));
    }

    private function login(string $email, string $password = 'secret-pass')
    {
        return $this->postJson('/api/v1/admin/login', compact('email', 'password'));
    }

    // ── الصلاحيات (D1.3) ─────────────────────────────

    public function test_admin_has_every_permission(): void
    {
        $admin = $this->userWithRole('admin');

        $this->assertEqualsCanonicalizing(array_keys(config('panel.permissions')), $admin->panelPermissions());
        $this->assertTrue($admin->can('settings.manage'));
    }

    public function test_staff_and_accountant_get_only_their_permissions(): void
    {
        $staff = $this->userWithRole('staff');
        $accountant = $this->userWithRole('accountant');

        $this->assertTrue($staff->can('baskets.manage'));
        $this->assertFalse($staff->can('payments.manage'));
        $this->assertFalse($staff->can('settings.manage'));

        $this->assertTrue($accountant->can('payments.manage'));
        $this->assertFalse($accountant->can('baskets.manage'));
    }

    public function test_customer_and_inactive_users_have_no_panel_permissions(): void
    {
        $customer = $this->userWithRole('customer');
        $this->assertSame([], $customer->panelPermissions());
        $this->assertFalse($customer->can('dashboard.view'));

        $suspended = $this->userWithRole('admin', ['email' => 'off@wasla.test', 'is_active' => false]);
        $this->assertFalse($suspended->can('dashboard.view'));
    }

    // ── الدخول والخروج (D1.4) ───────────────────────

    public function test_admin_can_log_in_and_receives_expiring_panel_token(): void
    {
        $this->userWithRole('admin');

        $res = $this->login('admin@wasla.test')
            ->assertOk()
            ->assertJsonPath('user.role', 'admin')
            ->assertJsonStructure(['token', 'expires_at', 'user' => ['id', 'name', 'email', 'role', 'permissions']]);

        $token = PersonalAccessToken::findToken($res->json('token'));
        $this->assertSame(['panel'], $token->abilities);
        $this->assertNotNull($token->expires_at);
    }

    public function test_email_is_case_insensitive(): void
    {
        $this->userWithRole('staff');

        $this->login('STAFF@Wasla.test')->assertOk()->assertJsonPath('user.role', 'staff');
    }

    public function test_wrong_password_customer_and_unknown_email_get_the_same_answer(): void
    {
        $this->userWithRole('admin');
        $this->userWithRole('customer');

        $wrong = $this->login('admin@wasla.test', 'nope')->assertStatus(401)->json('message');
        $customer = $this->login('customer@wasla.test')->assertStatus(401)->json('message');
        $unknown = $this->login('ghost@wasla.test')->assertStatus(401)->json('message');

        $this->assertSame($wrong, $customer);
        $this->assertSame($wrong, $unknown);
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_suspended_admin_cannot_log_in(): void
    {
        $this->userWithRole('admin', ['is_active' => false]);

        $this->login('admin@wasla.test')->assertStatus(403)->assertJsonPath('code', 'account_disabled');
    }

    public function test_login_requires_fields(): void
    {
        $this->postJson('/api/v1/admin/login', [])->assertStatus(422)->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_is_rate_limited(): void
    {
        $this->userWithRole('admin');

        for ($i = 0; $i < 5; $i++) {
            $this->login('admin@wasla.test', 'wrong');
        }

        $this->login('admin@wasla.test')->assertStatus(429);
    }

    public function test_me_returns_user_with_permissions(): void
    {
        $this->userWithRole('accountant');
        $token = $this->login('accountant@wasla.test')->json('token');

        $this->withToken($token)->getJson('/api/v1/admin/me')
            ->assertOk()
            ->assertJsonPath('user.role', 'accountant')
            ->assertJsonPath('user.permissions', config('panel.roles.accountant'));
    }

    public function test_me_requires_token(): void
    {
        $this->getJson('/api/v1/admin/me')->assertStatus(401);
    }

    public function test_logout_revokes_the_token(): void
    {
        $this->userWithRole('admin');
        $token = $this->login('admin@wasla.test')->json('token');

        $this->withToken($token)->postJson('/api/v1/admin/logout')->assertOk();
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_storefront_token_of_an_admin_cannot_open_the_panel(): void
    {
        $admin = $this->userWithRole('admin');
        $storeToken = $admin->createToken('storefront')->plainTextToken;

        $this->withToken($storeToken)->getJson('/api/v1/admin/me')->assertStatus(403);
    }

    public function test_expired_panel_token_is_rejected(): void
    {
        $admin = $this->userWithRole('admin');
        $token = $admin->createToken('admin-panel', ['panel'], now()->subMinute())->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/admin/me')->assertStatus(401);
    }

    public function test_suspending_a_logged_in_user_locks_them_out(): void
    {
        $staff = $this->userWithRole('staff');
        $token = $this->login('staff@wasla.test')->json('token');

        $staff->update(['is_active' => false]);

        $this->withToken($token)->getJson('/api/v1/admin/me')->assertStatus(403);
        $this->assertSame(0, PersonalAccessToken::count());
    }

    // ── /api/users كان مفتوحاً ───────────────────────

    public function test_users_api_is_closed_to_guests(): void
    {
        $target = $this->userWithRole('admin');

        $this->getJson('/api/users')->assertStatus(401);
        $this->postJson('/api/users', ['name' => 'x', 'email' => 'x@x.test', 'password' => 'secret12'])->assertStatus(401);
        $this->putJson('/api/users/'.$target->id, ['password' => 'hacked123'])->assertStatus(401);

        $this->assertTrue(Hash::check('secret-pass', $target->fresh()->password));
    }

    public function test_users_api_is_refused_without_customers_permission(): void
    {
        $this->userWithRole('accountant');
        $token = $this->login('accountant@wasla.test')->json('token');

        $this->withToken($token)->getJson('/api/users')->assertStatus(403);
    }

    public function test_users_api_works_for_staff_with_customers_permission(): void
    {
        $this->userWithRole('staff');
        $token = $this->login('staff@wasla.test')->json('token');

        $this->withToken($token)->getJson('/api/users')->assertOk();
    }
}
