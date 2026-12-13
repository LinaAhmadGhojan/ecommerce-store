<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\Admin\AuditController;
use App\Models\AuditLog;
use App\Models\ExchangeRate;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use LogicException;
use ReflectionClass;
use Tests\TestCase;

/** D9 — سجل النشاط، وحماية كل مسارات اللوحة. */
class AdminAuditAndRoutesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        ExchangeRate::create(['from_currency' => 'AED', 'to_currency' => 'SYP', 'rate' => 38, 'product_fee_aed' => 75, 'accessory_fee_aed' => 50, 'is_current' => true]);
    }

    private function user(string $role, string $name = 'x'): User
    {
        return User::create([
            'name' => $name, 'email' => uniqid($role).'@wasla.test', 'password' => Hash::make('secret-pass-123'),
            'role_id' => Role::where('name', $role)->value('id'), 'is_active' => true,
        ]);
    }

    private function as(User $u)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($u->createToken(config('panel.token_name'), [config('panel.token_ability')], now()->addHour())->plainTextToken);
    }

    // ── سجل النشاط ───────────────────────────────────

    public function test_every_change_is_logged_with_who_what_and_subject(): void
    {
        $admin = $this->user('admin', 'المديرة');
        $api = $this->as($admin);

        $id = $api->postJson('/api/v1/admin/baskets', ['title' => 'سلة', 'exchange_rate' => 38])->json('basket.id');
        $api->patchJson("/api/v1/admin/baskets/$id", ['cartons_count' => 2])->assertOk();
        $api->putJson('/api/v1/admin/settings/rate', ['rate' => 40])->assertOk();
        $api->getJson('/api/v1/admin/baskets')->assertOk();            // القراءة لا تُسجَّل

        $this->assertSame(3, AuditLog::count());
        $log = AuditLog::where('action', 'api.v1.admin.baskets.update')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('basket', $log->subject_type);
        $this->assertSame($id, $log->subject_id);
        $this->assertSame(2, $log->details['cartons_count']);

        $api->getJson('/api/v1/admin/audit')->assertOk()
            ->assertJsonPath('data.0.label', 'تغيير سعر الصرف')
            ->assertJsonPath('data.0.user', 'المديرة')
            ->assertJsonPath('data.1.href', "/baskets/$id");
    }

    public function test_passwords_are_never_stored(): void
    {
        $api = $this->as($this->user('admin'));
        $api->postJson('/api/v1/admin/staff', ['name' => 'ريم', 'email' => 'reem@wasla.test', 'role' => 'staff', 'password' => 'super-secret-pass'])->assertCreated();

        $log = AuditLog::where('action', 'api.v1.admin.staff.store')->firstOrFail();
        $this->assertArrayNotHasKey('password', $log->details);
        $this->assertStringNotContainsString('super-secret-pass', json_encode($log->details));
    }

    public function test_failed_login_is_recorded_with_email_but_no_password(): void
    {
        $this->user('admin');
        $this->postJson('/api/v1/admin/login', ['email' => 'intruder@x.test', 'password' => 'guess-123'])->assertStatus(401);

        $log = AuditLog::where('action', 'api.v1.admin.login')->firstOrFail();
        $this->assertSame(401, $log->status);
        $this->assertSame('intruder@x.test', $log->details['email']);
        $this->assertArrayNotHasKey('password', $log->details);
    }

    public function test_rejected_actions_are_logged_as_failed(): void
    {
        $api = $this->as($this->user('admin'));
        $api->putJson('/api/v1/admin/settings/rate', ['rate' => 0])->assertStatus(422);

        $api->getJson('/api/v1/admin/audit?failed=1')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.ok', false);
    }

    public function test_audit_rows_cannot_be_changed(): void
    {
        $log = AuditLog::create(['action' => 'x', 'status' => 200]);

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_only_admin_sees_the_audit_log(): void
    {
        $this->as($this->user('staff'))->getJson('/api/v1/admin/audit')->assertStatus(403);
        $this->as($this->user('accountant'))->getJson('/api/v1/admin/audit')->assertStatus(403);
    }

    // ── حماية المسارات ───────────────────────────────

    public function test_every_admin_api_route_requires_panel_login_and_audit(): void
    {
        $unprotected = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/admin')) {
                continue;
            }
            $mw = $route->gatherMiddleware();
            if ($route->getName() === 'api.v1.admin.login') {
                $this->assertContains('panel.audit', $mw);

                continue;
            }
            if (! in_array('auth:sanctum', $mw, true) || ! in_array('panel', $mw, true) || ! in_array('panel.audit', $mw, true)) {
                $unprotected[] = $route->methods()[0].' '.$route->uri();
            }
        }

        $this->assertSame([], $unprotected, 'مسارات لوحة بلا حماية: '.implode(', ', $unprotected));
    }

    public function test_every_write_route_has_an_arabic_label_in_the_audit_log(): void
    {
        $labels = (new ReflectionClass(AuditController::class))->getConstant('LABELS');
        $missing = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/admin') || ! array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE'])) {
                continue;
            }
            if ($route->getName() !== 'api.v1.admin.alerts.read' && ! isset($labels[$route->getName()])) {
                $missing[] = $route->getName();
            }
        }

        $this->assertSame([], $missing, 'عمليات بلا وصف عربي في سجل النشاط');
    }
}
