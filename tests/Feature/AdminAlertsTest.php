<?php

namespace Tests\Feature;

use App\Models\AdminAlert;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** D8.1 — جرس اللوحة: ظهور حسب الصلاحية، قراءة لكل موظفة، after_id، روابط اللوحة الجديدة. */
class AdminAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => $role, 'email' => uniqid($role).'@wasla.test', 'password' => Hash::make('x'),
            'role_id' => Role::where('name', $role)->value('id'), 'is_active' => true,
        ]);
    }

    private function as(User $u)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($u->createToken(config('panel.token_name'), [config('panel.token_ability')], now()->addHour())->plainTextToken);
    }

    private function alert(string $type, array $meta = []): AdminAlert
    {
        return AdminAlert::create(['type' => $type, 'title' => $type, 'meta' => $meta]);
    }

    public function test_each_role_sees_only_its_alerts_with_panel_links(): void
    {
        $this->alert('order_new', ['order_id' => 7]);
        $this->alert('payment_receipt', ['purchase_request_id' => 3]);
        $this->alert('express_new', ['express_id' => 5]);

        $this->as($this->user('admin'))->getJson('/api/v1/admin/alerts')->assertOk()
            ->assertJsonPath('unread', 3)
            ->assertJsonPath('items.0.href', '/orders/express/5')
            ->assertJsonPath('items.1.href', '/payments')
            ->assertJsonPath('items.2.href', '/orders/store/7')
            ->assertJsonPath('items.0.loud', true);

        // المحاسبة: الدفعات فقط · الموظفة: الطلبات والإكسبرس بلا الدفعات
        $this->as($this->user('accountant'))->getJson('/api/v1/admin/alerts')->assertJsonPath('unread', 1)->assertJsonPath('items.0.type', 'payment_receipt');
        $this->as($this->user('staff'))->getJson('/api/v1/admin/alerts')->assertJsonPath('unread', 2);
    }

    public function test_reading_is_per_person(): void
    {
        $a = $this->alert('order_new', ['order_id' => 1]);
        $this->alert('order_new', ['order_id' => 2]);
        $admin = $this->user('admin');
        $staff = $this->user('staff');

        $this->as($admin)->postJson('/api/v1/admin/alerts/read', ['ids' => [$a->id]])->assertOk()->assertJsonPath('unread', 1);
        $this->as($staff)->getJson('/api/v1/admin/alerts')->assertJsonPath('unread', 2);

        $this->as($admin)->postJson('/api/v1/admin/alerts/read')->assertJsonPath('unread', 0);
        $this->as($admin)->getJson('/api/v1/admin/alerts')->assertJsonPath('items.0.read', true);
    }

    public function test_polling_with_after_id_returns_only_new(): void
    {
        $first = $this->alert('order_new', ['order_id' => 1]);
        $admin = $this->user('admin');

        $this->as($admin)->getJson('/api/v1/admin/alerts')->assertJsonPath('latest_id', $first->id);
        $second = $this->alert('order_new', ['order_id' => 2]);

        $this->as($admin)->getJson("/api/v1/admin/alerts?after_id={$first->id}")
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $second->id)
            ->assertJsonPath('latest_id', $second->id);
    }

    public function test_old_alerts_are_hidden_after_30_days(): void
    {
        $old = $this->alert('order_new');
        $old->forceFill(['created_at' => now()->subDays(31)])->save();

        $this->as($this->user('admin'))->getJson('/api/v1/admin/alerts')->assertJsonPath('unread', 0);
    }

    public function test_new_link_request_creates_an_alert(): void
    {
        $customer = $this->user('customer');
        app(\App\Actions\ExternalShopping\CreatePurchaseRequestAction::class)->execute($customer, [
            'url' => 'https://example.test/p/1',
            'items' => [['product_name' => 'فستان', 'quantity' => 1]],
        ]);

        $this->assertSame(1, AdminAlert::where('type', 'link_new')->count());
    }

    public function test_alerts_require_panel_login(): void
    {
        $this->getJson('/api/v1/admin/alerts')->assertStatus(401);
    }
}
