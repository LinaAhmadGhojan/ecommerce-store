<?php

namespace Tests\Feature;

use App\Models\ExchangeRate;
use App\Models\Role;
use App\Models\ShipmentStage;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** D7 — الإعدادات (الصرف، الكرتون، العربون، المراحل) والموظفون (إضافة، دور، إيقاف، كلمة مرور). */
class AdminSettingsStaffTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = $this->user('admin', 'المديرة');
    }

    private function user(string $role, string $name, bool $active = true): User
    {
        return User::create([
            'name' => $name, 'email' => uniqid($role).'@wasla.test', 'password' => Hash::make('secret-pass'),
            'role_id' => Role::where('name', $role)->value('id'), 'is_active' => $active,
        ]);
    }

    private function as(User $u)
    {
        return $this->withToken($u->createToken(config('panel.token_name'), [config('panel.token_ability')], now()->addHour())->plainTextToken);
    }

    private function activeAdmins(): int
    {
        return User::where('is_active', true)->whereHas('role', fn ($r) => $r->where('name', 'admin'))->count();
    }

    // ── الإعدادات ────────────────────────────────────

    public function test_new_rate_is_saved_with_history_and_used_by_new_baskets(): void
    {
        $api = $this->as($this->admin);

        $api->putJson('/api/v1/admin/settings/rate', ['rate' => 40, 'note' => 'سعر الأسبوع'])->assertOk()
            ->assertJsonPath('exchange_rate.rate', 40)
            ->assertJsonPath('exchange_rate.set_by', 'المديرة')
            ->assertJsonPath('exchange_rate.history.0.note', 'سعر الأسبوع');

        // السعر الجديد يُعبّأ مسبقاً بنموذج السلة (يرجع من قائمة السلال) والموظفة هي اللي تثبّته
        $this->assertEquals(40, $api->getJson('/api/v1/admin/baskets')->json('current_exchange_rate'));
        $basket = $api->postJson('/api/v1/admin/baskets', ['title' => 'سلة', 'exchange_rate' => 40])->assertCreated();
        $this->assertEquals(40, $basket->json('basket.exchange_rate'));
        $this->assertSame(1, ExchangeRate::where('is_current', true)->count());
    }

    public function test_carton_fee_and_deposit_apply_to_new_baskets(): void
    {
        $api = $this->as($this->admin);

        $api->putJson('/api/v1/admin/settings/general', ['carton_fee_aed' => 180, 'deposit_percent' => 50])->assertOk()
            ->assertJsonPath('carton_fee_aed', 180)
            ->assertJsonPath('deposit_percent', 50);

        $id = $api->postJson('/api/v1/admin/baskets', ['title' => 'سلة', 'exchange_rate' => 38])->json('basket.id');
        $c = $this->user('customer', 'سارة');
        $res = $api->postJson("/api/v1/admin/baskets/$id/customers", ['customer_id' => $c->id, 'items' => [['price_syp' => 10000]]])->assertCreated()
            ->assertJsonPath('summary.carton_fee_aed', 180)
            ->assertJsonPath('summary.deposit_percent', 50)
            ->assertJsonPath('customers.0.deposit_required_syp', 5000);

        // دفعت 4,000 من عربون 5,000 ← ما زالت «عربون ناقص»
        $pr = $res->json('customers.0.id');
        $api->postJson("/api/v1/admin/baskets/$id/customers/$pr/payments", ['amount_syp' => 4000, 'method' => 'cash'])
            ->assertJsonPath('summary.customers_without_deposit', 1);
    }

    public function test_settings_validation(): void
    {
        $api = $this->as($this->admin);

        $api->putJson('/api/v1/admin/settings/rate', ['rate' => 0])->assertStatus(422);
        $api->putJson('/api/v1/admin/settings/general', ['deposit_percent' => 150])->assertStatus(422);
    }

    public function test_stage_edit_and_ordered_stage_cannot_be_disabled(): void
    {
        $api = $this->as($this->admin);
        $left = ShipmentStage::where('key', 'left_uae')->first();
        $ordered = ShipmentStage::where('key', 'ordered')->first();

        $api->putJson("/api/v1/admin/settings/stages/{$left->id}", ['default_days' => 9, 'message_template' => 'طلبك بالطريق 🚚 {eta}'])->assertOk();
        $this->assertSame(9, $left->fresh()->default_days);

        $api->putJson("/api/v1/admin/settings/stages/{$ordered->id}", ['is_active' => false])->assertStatus(422);
    }

    public function test_staff_cannot_open_settings(): void
    {
        $this->as($this->user('staff', 'موظفة'))->getJson('/api/v1/admin/settings')->assertStatus(403);
    }

    // ── الموظفون ──────────────────────────────────────

    public function test_admin_adds_staff_who_can_then_log_in(): void
    {
        $this->as($this->admin)->postJson('/api/v1/admin/staff', [
            'name' => 'ريم', 'email' => 'Reem@Wasla.test', 'phone' => '0933-000-111', 'role' => 'accountant', 'password' => 'long-enough-pass',
        ])->assertCreated()->assertJsonPath('user.role', 'accountant')->assertJsonPath('user.phone', '0933000111');

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/admin/login', ['email' => 'reem@wasla.test', 'password' => 'long-enough-pass'])->assertOk()
            ->assertJsonPath('user.role', 'accountant');
    }

    public function test_short_password_and_duplicate_email_are_refused(): void
    {
        $api = $this->as($this->admin);

        $api->postJson('/api/v1/admin/staff', ['name' => 'xy', 'email' => 'a@b.test', 'role' => 'staff', 'password' => 'short'])->assertStatus(422);
        $api->postJson('/api/v1/admin/staff', ['name' => 'xy', 'email' => $this->admin->email, 'role' => 'staff', 'password' => 'long-enough-pass'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_suspending_staff_revokes_their_panel_sessions(): void
    {
        $staff = $this->user('staff', 'موظفة');
        $staff->createToken(config('panel.token_name'), [config('panel.token_ability')], now()->addHour());

        $this->as($this->admin)->patchJson("/api/v1/admin/staff/{$staff->id}", ['is_active' => false])->assertOk()
            ->assertJsonPath('user.is_active', false);

        $this->assertSame(0, $staff->tokens()->count());
    }

    public function test_admin_cannot_lock_herself_out(): void
    {
        $api = $this->as($this->admin);

        $api->patchJson("/api/v1/admin/staff/{$this->admin->id}", ['is_active' => false])->assertStatus(422);
        $api->patchJson("/api/v1/admin/staff/{$this->admin->id}", ['role' => 'staff'])->assertStatus(422);
        $api->patchJson("/api/v1/admin/staff/{$this->admin->id}", ['name' => 'المديرة لينا'])->assertOk();
    }

    public function test_one_admin_may_demote_another_while_two_are_active(): void
    {
        $other = $this->user('admin', 'مديرة ثانية');

        $this->as($other)->patchJson("/api/v1/admin/staff/{$this->admin->id}", ['role' => 'staff'])->assertOk();
        $this->assertSame(1, $this->activeAdmins());
    }

    public function test_last_active_admin_cannot_be_suspended(): void
    {
        $other = $this->user('admin', 'الأخيرة');
        $this->admin->update(['is_active' => false]);
        $api = $this->as($other);

        // «الأخيرة» آخر مديرة فعّالة: لا يمكن إيقافها ولا تحويلها (حتى من نفسها)
        $api->patchJson("/api/v1/admin/staff/{$other->id}", ['is_active' => false])->assertStatus(422);
        $this->assertSame(1, $this->activeAdmins());
    }

    public function test_password_reset_revokes_sessions(): void
    {
        $staff = $this->user('staff', 'موظفة');
        $staff->createToken(config('panel.token_name'), [config('panel.token_ability')]);

        $this->as($this->admin)->postJson("/api/v1/admin/staff/{$staff->id}/password", ['password' => 'brand-new-pass'])->assertOk();

        $this->assertSame(0, $staff->tokens()->count());
        $this->assertTrue(Hash::check('brand-new-pass', $staff->fresh()->password));
    }

    public function test_customers_are_not_listed_or_editable_as_staff(): void
    {
        $c = $this->user('customer', 'زبونة');

        $this->as($this->admin)->getJson('/api/v1/admin/staff')->assertOk()
            ->assertJsonMissing(['name' => 'زبونة'])
            ->assertJsonCount(4, 'roles');
        $this->as($this->admin)->patchJson("/api/v1/admin/staff/{$c->id}", ['role' => 'admin'])->assertNotFound();
    }
}
