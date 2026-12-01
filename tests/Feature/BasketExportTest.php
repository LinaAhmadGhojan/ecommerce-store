<?php

namespace Tests\Feature;

use App\Models\ExchangeRate;
use App\Models\ProcurementBatch;
use App\Models\Role;
use App\Models\User;
use App\Services\Baskets\BasketExport;
use App\Services\Baskets\BasketService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** ملفات السلة: ورقة الفرز + ليبلات الزبائن (PDF). */
class BasketExportTest extends TestCase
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

    private function image(string $color): UploadedFile
    {
        $img = imagecreatetruecolor(600, 800);
        imagefill($img, 0, 0, hexdec($color));
        ob_start();
        imagejpeg($img);

        return UploadedFile::fake()->createWithContent('p.jpg', (string) ob_get_clean());
    }

    private function basket(): ProcurementBatch
    {
        $svc = app(BasketService::class);
        $basket = $svc->create([], $this->admin);

        $waad = $svc->quickCustomer('وعد المطلق', '0933111222');
        $pr = $svc->addCustomer($basket, $waad, [['image' => $this->image('E86A92')], ['image' => $this->image('4A90D9')]], 'اتصلي قبل', ['agreed_total_syp' => 122000, 'pickup_location' => 'انخل']);
        $svc->recordPayment($basket, $pr, 40000, 'cash', null, $this->admin);

        $sara = $svc->quickCustomer('سارة', null);
        $pr2 = $svc->addCustomer($basket, $sara, [['image' => $this->image('2BB673')]], null, ['agreed_total_syp' => 90000, 'pickup_location' => 'دمشق - المزة']);
        $svc->recordPayment($basket, $pr2, 90000, 'sham_cash', null, $this->admin);

        $svc->addCustomer($basket, $svc->quickCustomer('هبة', null), [['image' => $this->image('F5A623')], ['price_syp' => 25000]]);

        return $basket->fresh();
    }

    private function pages(string $path): int
    {
        return preg_match_all('/\/Type\s*\/Page[^s]/', (string) file_get_contents($path));
    }

    private function keep(array $file): void
    {
        if ($dir = env('EXPORT_SAMPLES_DIR')) {
            copy($file['path'], rtrim($dir, '/').'/'.$file['name']);
        }
    }

    public function test_sheet_and_labels_are_generated(): void
    {
        $basket = $this->basket();
        $export = app(BasketExport::class);

        $sheet = $export->sheet($basket);
        $this->assertFileExists($sheet['path']);
        $this->assertStringStartsWith('%PDF', file_get_contents($sheet['path']));
        $this->assertSame('ورقة-الفرز-سلة-'.$basket->id.'.pdf', $sheet['name']);
        $this->keep($sheet);

        $labels = $export->labels($basket);
        $this->assertSame(3, $this->pages($labels['path']));   // صفحة لكل زبونة
        $this->keep($labels);

        $one = $export->labels($basket, $basket->purchaseRequests()->orderBy('id')->value('id'));
        $this->assertSame(1, $this->pages($one['path']));
        $this->assertSame('ليبل-وعد-المطلق.pdf', $one['name']);

        array_map(fn ($f) => @unlink($f['path']), [$sheet, $labels, $one]);
    }

    public function test_panel_download_endpoints(): void
    {
        $basket = $this->basket();
        $token = $this->admin->createToken('admin-panel', ['panel'])->plainTextToken;

        $res = $this->withToken($token)->get("/api/v1/admin/baskets/{$basket->id}/export/sheet");
        $res->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('content-type'));
        $this->assertStringContainsString('attachment', (string) $res->headers->get('content-disposition'));

        $pr = $basket->purchaseRequests()->orderBy('id')->value('id');
        $this->withToken($token)->get("/api/v1/admin/baskets/{$basket->id}/export/labels?customer={$pr}")->assertOk();
    }

    public function test_label_for_customer_of_another_basket_is_404(): void
    {
        $basket = $this->basket();
        $token = $this->admin->createToken('admin-panel', ['panel'])->plainTextToken;

        $this->withToken($token)->get("/api/v1/admin/baskets/{$basket->id}/export/labels?customer=999999")->assertNotFound();
    }

    public function test_accountant_without_baskets_permission_is_forbidden(): void
    {
        $basket = $this->basket();
        $token = $this->user('accountant')->createToken('admin-panel', ['panel'])->plainTextToken;

        $this->withToken($token)->get("/api/v1/admin/baskets/{$basket->id}/export/sheet")->assertForbidden();
    }
}
