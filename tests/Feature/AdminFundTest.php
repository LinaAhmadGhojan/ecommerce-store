<?php

namespace Tests\Feature;

use App\Models\ExchangeRate;
use App\Models\FundEntry;
use App\Models\ProcurementBatch;
use App\Models\Role;
use App\Models\User;
use App\Services\Baskets\BasketService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** صفحة الصندوق والأرشفة باللوحة. */
class AdminFundTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('public');
        ExchangeRate::create(['from_currency' => 'AED', 'to_currency' => 'SYP', 'rate' => 38, 'product_fee_aed' => 75, 'accessory_fee_aed' => 50, 'is_current' => true]);
        $this->admin = $this->user('admin');
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => 'حساب '.$role, 'email' => uniqid().'@wasla.test', 'password' => Hash::make('x'),
            'role_id' => Role::where('name', $role)->value('id'), 'is_active' => true,
        ]);
    }

    private function token(User $u): string
    {
        return $u->createToken('admin-panel', ['panel'])->plainTextToken;
    }

    private function closedBasket(): ProcurementBatch
    {
        $svc = app(BasketService::class);
        $basket = $svc->create([], $this->admin);
        $pr = $svc->addCustomer($basket, $svc->quickCustomer('لمى', null), [['price_syp' => 500000]], null, []);
        $svc->recordPayment($basket, $pr, 500000, 'cash', null, $this->admin);
        $svc->update($basket, ['shein_total_aed' => 1000, 'cartons_count' => 1, 'carton_fee_aed' => 165]);
        $svc->close($basket->fresh(), $this->admin);

        return $basket->fresh();
    }

    public function test_fund_movements_and_balance(): void
    {
        $t = $this->token($this->admin);

        $this->withToken($t)->postJson('/api/v1/admin/fund/entries', ['type' => 'deposit', 'amount_syp' => 300000])->assertCreated();
        $this->withToken($t)->postJson('/api/v1/admin/fund/entries', ['type' => 'withdraw', 'amount_syp' => 100000])->assertStatus(422);   // بلا سبب
        $this->withToken($t)->postJson('/api/v1/admin/fund/entries', ['type' => 'withdraw', 'amount_syp' => 900000, 'note' => 'x'])->assertStatus(422);
        $this->withToken($t)->postJson('/api/v1/admin/fund/entries', ['type' => 'withdraw', 'amount_syp' => 100000, 'note' => 'أكياس'])->assertCreated();
        $this->withToken($t)->postJson('/api/v1/admin/fund/entries', ['type' => 'adjust', 'amount_syp' => 195000, 'note' => 'عدّينا'])->assertCreated();

        $res = $this->withToken($t)->getJson('/api/v1/admin/fund')->assertOk();
        $res->assertJsonPath('balance_syp', 195000)
            ->assertJsonPath('totals.in_syp', 300000)
            ->assertJsonPath('totals.out_syp', 105000)
            ->assertJsonPath('data.0.type_label', 'موازنة');
    }

    public function test_archive_then_add_share(): void
    {
        $basket = $this->closedBasket();
        $t = $this->token($this->admin);

        $this->withToken($t)->getJson("/api/v1/admin/baskets/{$basket->id}/archive")
            ->assertOk()->assertJsonPath('profit_syp', 455730)->assertJsonPath('share_syp', 45573);

        $this->withToken($t)->postJson("/api/v1/admin/baskets/{$basket->id}/fund-share", ['amount_syp' => 45573])->assertStatus(422);  // قبل الأرشفة
        $this->withToken($t)->postJson("/api/v1/admin/baskets/{$basket->id}/archive")->assertOk();
        $this->withToken($t)->postJson("/api/v1/admin/baskets/{$basket->id}/archive")->assertStatus(422);  // مرة وحدة
        $this->withToken($t)->postJson("/api/v1/admin/baskets/{$basket->id}/fund-share", ['amount_syp' => 45573])->assertCreated();
        $this->withToken($t)->postJson("/api/v1/admin/baskets/{$basket->id}/fund-share", ['amount_syp' => 1])->assertStatus(422);  // مرة وحدة

        $this->assertSame(45573, (int) FundEntry::sum('amount_syp'));
        $this->withToken($t)->getJson('/api/v1/admin/fund')->assertJsonPath('archived.0.share_syp', 45573);
    }

    public function test_open_basket_cannot_be_archived(): void
    {
        $basket = app(BasketService::class)->create([], $this->admin);
        $this->withToken($this->token($this->admin))->postJson("/api/v1/admin/baskets/{$basket->id}/archive")->assertStatus(422);
    }

    public function test_staff_and_accountant_cannot_see_fund(): void
    {
        $this->withToken($this->token($this->user('staff')))->getJson('/api/v1/admin/fund')->assertForbidden();
        $this->forgetGuards();
        $this->withToken($this->token($this->user('accountant')))->getJson('/api/v1/admin/fund')->assertForbidden();
    }

    private function forgetGuards(): void
    {
        $this->app['auth']->forgetGuards();
    }
}
