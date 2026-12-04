<?php

namespace Tests\Feature;

use App\Models\ExchangeRate;
use App\Models\ProcurementBatch;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\Role;
use App\Models\User;
use App\Services\Baskets\BasketExport;
use App\Services\Baskets\BasketService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** الفرز بالصور والطرود: وصلت / ناقصة / تالفة، الخصم، التغليف ورمز QR. */
class BasketSortingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('public');
        ExchangeRate::create(['from_currency' => 'AED', 'to_currency' => 'SYP', 'rate' => 38, 'product_fee_aed' => 75, 'accessory_fee_aed' => 50, 'is_current' => true]);
        $this->admin = User::create(['name' => 'المديرة', 'email' => 'a@wasla.test', 'password' => Hash::make('x'), 'role_id' => Role::where('name', 'admin')->value('id'), 'is_active' => true]);
        $this->token = $this->admin->createToken('admin-panel', ['panel'])->plainTextToken;
    }

    /** زبونة بمبلغ كلي 300 ألف ودفعت 300 ألف، وتلات قطع (وحدة بسعر 80 ألف) */
    private function closedBasket(): array
    {
        $svc = app(BasketService::class);
        $basket = $svc->create([], $this->admin);
        $pr = $svc->addCustomer($basket, $svc->quickCustomer('لمى', '0933000111'),
            [['price_syp' => 80000], ['product_name' => 'قطعة'], ['product_name' => 'قطعة']], null, ['agreed_total_syp' => 300000, 'pickup_location' => 'دمشق']);
        $svc->recordPayment($basket, $pr, 300000, 'cash', null, $this->admin);
        $svc->update($basket, ['cartons_count' => 1]);
        $svc->close($basket->fresh(), $this->admin);

        return [$basket->fresh(), $pr->fresh('items')];
    }

    private function api(string $method, string $url, array $data = [])
    {
        return $this->withToken($this->token)->json($method, '/api/v1/admin'.$url, $data);
    }

    public function test_sorting_flow_with_missing_item_deduction_and_pack(): void
    {
        [$basket, $pr] = $this->closedBasket();
        [$priced, $a, $b] = $pr->items->values()->all();

        $this->api('GET', "/baskets/{$basket->id}/sorting")->assertOk()
            ->assertJsonPath('progress.left', 3)->assertJsonPath('customers.0.name', 'لمى');

        $this->api('POST', "/baskets/{$basket->id}/items/{$a->id}/sort", ['status' => 'found'])->assertOk();
        $this->assertSame('sorting', $basket->fresh()->stage);   // أول قطعة فتحت الفرز

        // ما بيتغلّف قبل ما تنفرز كل القطع
        $this->api('POST', "/baskets/{$basket->id}/customers/{$pr->id}/pack")->assertStatus(422);

        $this->api('POST', "/baskets/{$basket->id}/items/{$priced->id}/sort", ['status' => 'missing'])->assertOk();   // خصم تلقائي = سعرها
        $this->api('POST', "/baskets/{$basket->id}/items/{$b->id}/sort", ['status' => 'damaged', 'deduct_syp' => 50000])->assertOk();

        $res = $this->api('GET', "/baskets/{$basket->id}/sorting")->assertOk();
        $res->assertJsonPath('progress.found', 1)->assertJsonPath('progress.missing', 1)->assertJsonPath('progress.damaged', 1)
            ->assertJsonPath('customers.0.deduct_syp', 130000)
            ->assertJsonPath('customers.0.due_syp', 170000)
            ->assertJsonPath('customers.0.credit_syp', 130000);   // دفعت 300 ومبلغها صار 170 = إلها 130

        $this->api('POST', "/baskets/{$basket->id}/customers/{$pr->id}/pack", ['carrier' => 'القدموس', 'waybill' => 'QD-1001'])->assertOk();
        $pr->refresh();
        $this->assertMatchesRegularExpression('/^W\d+-\d+-[A-Z0-9]{4}$/', $pr->parcel_code);
        $this->assertSame('القدموس', $pr->carrier);

        // بعد التغليف ما بتتعدّل القطع إلا بعد إلغاء التغليف
        $this->api('POST', "/baskets/{$basket->id}/items/{$a->id}/sort", ['status' => 'missing'])->assertStatus(422);
        $this->api('DELETE', "/baskets/{$basket->id}/customers/{$pr->id}/pack")->assertOk();
        $code = $pr->parcel_code;
        $this->api('POST', "/baskets/{$basket->id}/customers/{$pr->id}/pack")->assertOk();
        $this->assertSame($code, $pr->fresh()->parcel_code);   // نفس الرمز
    }

    public function test_label_has_parcel_qr(): void
    {
        [$basket, $pr] = $this->closedBasket();
        foreach ($pr->items as $it) {
            $this->api('POST', "/baskets/{$basket->id}/items/{$it->id}/sort", ['status' => 'found']);
        }
        $this->api('POST', "/baskets/{$basket->id}/customers/{$pr->id}/pack", ['carrier' => 'القدموس', 'waybill' => 'QD-1001'])->assertOk();

        $file = app(BasketExport::class)->labels($basket->fresh(), $pr->id);
        $this->assertStringStartsWith('%PDF', file_get_contents($file['path']));
        if ($dir = env('EXPORT_SAMPLES_DIR')) {
            copy($file['path'], rtrim($dir, '/').'/parcel-label.pdf');
        }
        @unlink($file['path']);
    }

    public function test_open_basket_cannot_be_sorted(): void
    {
        $svc = app(BasketService::class);
        $basket = $svc->create([], $this->admin);
        $pr = $svc->addCustomer($basket, $svc->quickCustomer('ريم', null), [['price_syp' => 1000]]);
        $item = $pr->items->first();

        $this->api('POST', "/baskets/{$basket->id}/items/{$item->id}/sort", ['status' => 'found'])->assertStatus(422);
    }

    public function test_item_from_another_basket_is_404(): void
    {
        [$basket] = $this->closedBasket();
        [$other, $otherPr] = $this->closedBasket();

        $this->api('POST', "/baskets/{$basket->id}/items/{$otherPr->items->first()->id}/sort", ['status' => 'found'])->assertNotFound();
    }

    public function test_customer_receipt_and_label_plus_receipt(): void
    {
        [$basket, $pr] = $this->closedBasket();
        [$priced, $a, $b] = $pr->items->values()->all();
        $this->api('POST', "/baskets/{$basket->id}/items/{$a->id}/sort", ['status' => 'found']);
        $this->api('POST', "/baskets/{$basket->id}/items/{$b->id}/sort", ['status' => 'found']);
        $this->api('POST', "/baskets/{$basket->id}/items/{$priced->id}/sort", ['status' => 'missing']);
        $this->api('POST', "/baskets/{$basket->id}/customers/{$pr->id}/pack", ['carrier' => 'القدموس', 'waybill' => 'QD-1001']);

        $export = app(BasketExport::class);
        $one = $export->receipts($basket->fresh(), $pr->id);
        $this->assertSame('وصل-لمى.pdf', $one['name']);
        $both = $export->receipts($basket->fresh(), null, true);
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page[^s]/', file_get_contents($both['path'])));   // ليبل + وصل
        if ($dir = env('EXPORT_SAMPLES_DIR')) {
            copy($one['path'], rtrim($dir, '/').'/receipt.pdf');
        }
        @unlink($one['path']);
        @unlink($both['path']);

        $this->withToken($this->token)->get("/api/v1/admin/baskets/{$basket->id}/export/receipts?customer={$pr->id}")->assertOk();
        $this->withToken($this->token)->get("/api/v1/admin/baskets/{$basket->id}/export/parcels")->assertOk();
    }
}
