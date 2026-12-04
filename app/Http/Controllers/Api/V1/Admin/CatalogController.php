<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Catalog\SyncProductCatalogAction;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Vendor;
use App\Services\CurrencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * /api/v1/admin/catalog — متجر وصلة: المنتجات (ألوان × مقاسات × صور × مخزون)،
 * التصنيفات والماركات والمتاجر. نفس منطق اللوحة القديمة (SyncProductCatalogAction).
 */
class CatalogController extends Controller
{
    private const LOW_STOCK = 3;

    public function __construct(private CurrencyService $currency) {}

    // ── المنتجات ───────────────────────────────────────

    public function index(Request $request): JsonResponse
    {
        $q = Product::query()->with(['vendor:id,store_name', 'category:id,name,parent_id', 'category.parent:id,name'])
            ->withCount('variants')
            ->withSum('variants as stock_total', 'stock_qty')
            ->withCount(['variants as out_of_stock' => fn ($v) => $v->where('stock_qty', '<=', 0)])
            ->latest('id');

        if ($s = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('slug', 'like', "%{$s}%")
                ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', "%{$s}%")));
        }
        foreach (['vendor_id', 'category_id', 'brand_id'] as $f) {
            if ($v = $request->integer($f)) {
                $q->where($f, $v);
            }
        }
        match ($request->query('status')) {
            'active' => $q->where('is_active', true),
            'hidden' => $q->where('is_active', false),
            default => null,
        };
        match ($request->query('stock')) {
            'out' => $q->whereHas('variants', fn ($v) => $v->where('stock_qty', '<=', 0)),
            'low' => $q->whereHas('variants', fn ($v) => $v->whereBetween('stock_qty', [1, self::LOW_STOCK])),
            default => null,
        };

        $page = $q->paginate(24);

        return response()->json([
            'data' => collect($page->items())->map(fn (Product $p) => $this->row($p)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            'stats' => [
                'products' => Product::count(),
                'active' => Product::where('is_active', true)->count(),
                'out_of_stock' => Product::whereHas('variants', fn ($v) => $v->where('stock_qty', '<=', 0))->count(),
                'low_stock' => Product::whereHas('variants', fn ($v) => $v->whereBetween('stock_qty', [1, self::LOW_STOCK]))->count(),
            ],
        ]);
    }

    public function options(): JsonResponse
    {
        return response()->json([
            'vendors' => Vendor::orderBy('store_name')->get(['id', 'store_name'])->map(fn ($v) => ['id' => $v->id, 'name' => $v->store_name]),
            'categories' => $this->categoryOptions(),
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'rate' => [
                'aed_to_syp' => $this->currency->currentAedToSypRate(),
                'product_fee_aed' => $this->currency->productFeeAed(),
                'accessory_fee_aed' => $this->currency->accessoryFeeAed(),
            ],
            'low_stock' => self::LOW_STOCK,
        ]);
    }

    public function show(Product $product): JsonResponse
    {
        $product->load(['vendor', 'category.parent', 'brand', 'images', 'variants']);

        return response()->json([
            'product' => $this->row($product) + [
                'description' => $product->description,
                'vendor_id' => $product->vendor_id,
                'category_id' => $product->category_id,
                'brand_id' => $product->brand_id,
                'sale_price' => $product->sale_price !== null ? (float) $product->sale_price : null,
                'sale_price_syp' => $product->sale_price_syp,
                'pricing_type' => $product->pricing_type,
                'is_featured' => (bool) $product->is_featured,
                'allow_return' => (bool) $product->allow_return,
                'allow_exchange' => (bool) $product->allow_exchange,
                'return_days' => $product->return_days,
                'exchange_days' => $product->exchange_days,
                'source_url' => $product->source_url,
            ],
            'colors' => collect($product->colorCatalog())->map(fn ($g) => $this->color($product, $g))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->productRules(), $this->messages());
        $this->assertSale($data['sale_price'] ?? null, (float) $data['price']);
        $data['slug'] = $this->uniqueSlug($data['name']);
        $data['is_active'] = $data['is_active'] ?? false;   // منتج جديد مخفي لحد ما تضيفي ألوانه وصوره
        $product = Product::create($data);

        return response()->json(['id' => $product->id], 201);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $data = $request->validate($this->productRules(true), $this->messages());
        $this->assertSale($data['sale_price'] ?? null, (float) ($data['price'] ?? $product->price));
        if (isset($data['name']) && $data['name'] !== $product->name) {
            $data['slug'] = $this->uniqueSlug($data['name'], $product->id);
        }
        $product->update($data);

        return $this->show($product->fresh());
    }

    /** حذف المنتج إذا ما إله طلبات — وإلا منخفيه بس (الطلبات القديمة لازم تضل) */
    public function destroy(Product $product): JsonResponse
    {
        $ordered = Schema::hasTable('order_items') && DB::table('order_items')->where('product_id', $product->id)->exists();
        if ($ordered) {
            $product->update(['is_active' => false]);

            return response()->json(['deleted' => false, 'message' => 'المنتج إله طلبات — خفيناه بدل الحذف.']);
        }
        $product->delete();

        return response()->json(['deleted' => true]);
    }

    /** لون وصوره ومقاساته (إضافة أو تعديل) */
    public function saveColor(Request $request, Product $product, SyncProductCatalogAction $sync): JsonResponse
    {
        $strip = fn ($v) => $v === null || $v === '' ? $v : str_replace([',', '،', ' '], '', (string) $v);
        $sizes = collect($request->input('sizes', []))->map(fn ($r) => is_array($r) ? ['price' => $strip($r['price'] ?? null)] + $r : $r)->all();
        $request->merge(['sizes' => $sizes]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'key' => ['nullable', 'string', 'max:80'],
            'original_key' => ['nullable', 'string', 'max:80'],
            'hex' => ['nullable', 'string', 'max:20'],
            'sizes' => ['nullable', 'array'],
            'sizes.*.id' => ['nullable', 'integer'],
            'sizes.*.size_key' => ['nullable', 'string', 'max:80'],
            'sizes.*.size_name' => ['required_with:sizes', 'string', 'max:80'],
            'sizes.*.sku' => ['nullable', 'string', 'max:80'],
            'sizes.*.price' => ['required_with:sizes', 'numeric', 'min:0'],
            'sizes.*.stock_qty' => ['required_with:sizes', 'integer', 'min:0'],
            'delete_images' => ['nullable', 'array'],
            'delete_images.*' => ['integer', 'exists:product_images,id'],
            'images' => ['nullable', 'array'],
            'images.*' => ['image', 'max:8192'],
        ], [
            'name.required' => 'اكتبي اسم اللون.',
            'sizes.*.size_name.required_with' => 'كل مقاس بدّه اسم.',
            'sizes.*.price.required_with' => 'كل مقاس بدّه سعر.',
            'images.*.image' => 'الملف لازم يكون صورة.',
        ]);

        $files = $request->file('images', []);
        $key = $sync->syncOneColor($product, [
            'name' => $data['name'],
            'key' => $data['key'] ?? '',
            'original_key' => $data['original_key'] ?? '',
            'hex' => $data['hex'] ?? null,
            'sizes' => $data['sizes'] ?? [],
        ], is_array($files) ? $files : [$files], $data['delete_images'] ?? []);

        return $this->show($product->fresh())->setStatusCode(200)->header('X-Color-Key', $key);
    }

    public function deleteColor(Product $product, string $key, SyncProductCatalogAction $sync): JsonResponse
    {
        $sync->deleteColor($product, $key);

        return $this->show($product->fresh());
    }

    /** تعديل سريع للمخزون من القائمة */
    public function stock(Request $request, ProductVariant $variant): JsonResponse
    {
        $data = $request->validate(['stock_qty' => ['required', 'integer', 'min:0', 'max:100000']]);
        $variant->update($data);

        return response()->json(['id' => $variant->id, 'stock_qty' => $variant->stock_qty]);
    }

    // ── التصنيفات والماركات والمتاجر ─────────────────────

    public function taxonomy(): JsonResponse
    {
        return response()->json([
            'categories' => Category::withCount('products')->orderBy('parent_id')->orderBy('name')->get(['id', 'name', 'parent_id', 'is_active'])
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'parent_id' => $c->parent_id, 'is_active' => (bool) $c->is_active, 'products' => $c->products_count]),
            'brands' => Brand::withCount('products')->orderBy('name')->get(['id', 'name', 'is_active'])
                ->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'is_active' => (bool) $b->is_active, 'products' => $b->products_count]),
            'vendors' => Vendor::withCount('products')->orderBy('store_name')->get()
                ->map(fn ($v) => [
                    'id' => $v->id, 'name' => $v->store_name, 'phone' => $v->contact_phone, 'status' => $v->status,
                    'is_open' => (bool) $v->is_open, 'commission_rate' => $v->commission_rate !== null ? (float) $v->commission_rate : null, 'products' => $v->products_count,
                ]),
        ]);
    }

    public function saveCategory(Request $request, ?Category $category = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id', Rule::notIn([$category?->id])],
            'is_active' => ['sometimes', 'boolean'],
        ], ['name.required' => 'اكتبي اسم التصنيف.', 'parent_id.not_in' => 'التصنيف ما بيكون أب لحاله.']);

        $category ??= new Category(['is_active' => true]);
        $category->fill($data);
        if (! $category->slug || $category->isDirty('name')) {
            $category->slug = $this->uniqueSlugFor(Category::class, $data['name'], $category->id);
        }
        $category->save();

        return response()->json(['id' => $category->id], $category->wasRecentlyCreated ? 201 : 200);
    }

    public function saveBrand(Request $request, ?Brand $brand = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ], ['name.required' => 'اكتبي اسم الماركة.']);

        $brand ??= new Brand(['is_active' => true]);
        $brand->fill($data);
        if (! $brand->slug || $brand->isDirty('name')) {
            $brand->slug = $this->uniqueSlugFor(Brand::class, $data['name'], $brand->id);
        }
        $brand->save();

        return response()->json(['id' => $brand->id], $brand->wasRecentlyCreated ? 201 : 200);
    }

    public function saveVendor(Request $request, Vendor $vendor): JsonResponse
    {
        $data = $request->validate([
            'store_name' => ['sometimes', 'string', 'max:120'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'is_open' => ['sometimes', 'boolean'],
            'commission_rate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $vendor->update($data);

        return response()->json(['id' => $vendor->id]);
    }

    // ── مساعدات ───────────────────────────────────────

    private function row(Product $p): array
    {
        $kind = $p->pricingKind();

        return [
            'id' => $p->id,
            'name' => $p->name,
            'image_url' => $p->image ? $this->imageUrl($p->image) : null,
            'price' => $p->price !== null ? (float) $p->price : null,
            'price_syp' => $p->price_syp,
            'pricing_kind' => $kind,
            'is_active' => (bool) $p->is_active,
            'vendor' => $p->vendor?->store_name,
            'category' => $p->category ? trim(($p->category->parent?->name ? $p->category->parent->name.' › ' : '').$p->category->name) : null,
            'variants' => (int) ($p->variants_count ?? $p->variants()->count()),
            'stock_total' => (int) ($p->stock_total ?? $p->variants()->sum('stock_qty')),
            'out_of_stock' => (int) ($p->out_of_stock ?? $p->variants()->where('stock_qty', '<=', 0)->count()),
            'sales_count' => (int) $p->sales_count,
        ];
    }

    private function color(Product $product, array $g): array
    {
        return [
            'key' => $g['key'],
            'name' => $g['name'],
            'hex' => $g['hex'],
            'images' => $g['images']->map(fn ($img) => ['id' => $img->id, 'url' => $this->imageUrl($img->url)])->values(),
            'sizes' => collect($g['sizes'])->map(fn ($row) => [
                'id' => $row['variant']->id,
                'size_name' => $row['size_name'],
                'size_key' => $row['size_key'],
                'sku' => $row['variant']->sku,
                'price' => (float) $row['variant']->price,
                'price_syp' => $this->currency->customerSyp((float) $row['variant']->price, $product->pricingKind()),
                'stock_qty' => (int) $row['variant']->stock_qty,
            ])->values(),
        ];
    }

    private function imageUrl(string $path): string
    {
        if (str_starts_with($path, 'http')) {
            return $path;
        }

        // صور المنتجات محفوظة بـ public/products (نفس اللوحة القديمة)
        return url('/'.ltrim($path, '/'));
    }

    private function categoryOptions(): array
    {
        $all = Category::orderBy('name')->get(['id', 'name', 'parent_id']);
        $byId = $all->keyBy('id');

        return $all->map(function ($c) use ($byId) {
            $path = [$c->name];
            $p = $c->parent_id ? $byId->get($c->parent_id) : null;
            for ($i = 0; $p && $i < 4; $i++) {
                array_unshift($path, $p->name);
                $p = $p->parent_id ? $byId->get($p->parent_id) : null;
            }

            return ['id' => $c->id, 'name' => implode(' › ', $path)];
        })->sortBy('name')->values()->all();
    }

    private function productRules(bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return [
            'name' => [$req, 'string', 'max:255'],
            'vendor_id' => [$req, 'integer', 'exists:stores,id'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['sometimes', 'nullable', 'integer', 'exists:brands,id'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'price' => [$req, 'numeric', 'min:0', 'max:1000000'],
            'sale_price' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000000'],
            'pricing_type' => ['sometimes', 'nullable', 'in:product,accessory'],
            'is_active' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
            'allow_return' => ['sometimes', 'boolean'],
            'allow_exchange' => ['sometimes', 'boolean'],
            'return_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:90'],
            'exchange_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:90'],
        ];
    }

    private function assertSale(mixed $sale, float $price): void
    {
        if ($sale !== null && (float) $sale >= $price) {
            throw \Illuminate\Validation\ValidationException::withMessages(['sale_price' => 'سعر التخفيض لازم يكون أقل من السعر الأساسي.']);
        }
    }

    private function messages(): array
    {
        return [
            'name.required' => 'اكتبي اسم المنتج.',
            'vendor_id.required' => 'اختاري المتجر.',
            'price.required' => 'اكتبي السعر.',
        ];
    }

    private function uniqueSlug(string $name, ?int $ignore = null): string
    {
        return $this->uniqueSlugFor(Product::class, $name, $ignore);
    }

    private function uniqueSlugFor(string $model, string $name, ?int $ignore = null): string
    {
        $base = Str::slug($name) ?: 'item-'.Str::lower(Str::random(6));
        $slug = $base;
        for ($i = 2; $model::where('slug', $slug)->when($ignore, fn ($q) => $q->where('id', '!=', $ignore))->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
