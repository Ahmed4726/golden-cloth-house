<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Fabric;
use App\Models\Product;
use App\Support\Code128Barcode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'status' => ['nullable', 'in:active,hidden'],
        ]);

        $search = trim($filters['q'] ?? '');

        return view('products.index', [
            'products' => Product::with(['categoryRelation', 'brand'])
                ->when($search !== '', function ($query) use ($search) {
                    $query->where(function ($query) use ($search) {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('sku', 'like', "%{$search}%");
                    });
                })
                ->when($filters['category_id'] ?? null, fn ($query, $categoryId) => $query->where('category_id', $categoryId))
                ->when($filters['brand_id'] ?? null, fn ($query, $brandId) => $query->where('brand_id', $brandId))
                ->when(isset($filters['status']), fn ($query) => $query->where('active', $filters['status'] === 'active'))
                ->orderByDesc('featured')
                ->orderBy('sort_order')
                ->latest()
                ->paginate(10)
                ->withQueryString(),
            'categories' => Category::orderBy('name')->get(),
            'brands' => Brand::orderBy('name')->get(),
        ]);
    }

    public function updateBulkSale(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'product_ids' => ['required', 'array', 'min:1', 'max:100'],
            'product_ids.*' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'action' => ['required', 'in:apply,remove'],
            'discount_percent' => ['exclude_unless:action,apply', 'required', 'numeric', 'gt:0', 'max:100'],
        ]);

        $discountPercent = (float) ($validated['discount_percent'] ?? 0);
        $updatedCount = DB::transaction(function () use ($validated, $discountPercent): int {
            $products = Product::whereKey($validated['product_ids'])
                ->lockForUpdate()
                ->get();

            foreach ($products as $product) {
                $hasExistingSale = $product->compare_at_price !== null
                    && (float) $product->compare_at_price > (float) $product->price;
                $originalPrice = $hasExistingSale
                    ? (float) $product->compare_at_price
                    : (float) $product->price;

                if ($validated['action'] === 'apply') {
                    $product->update([
                        'price' => round($originalPrice * (1 - ($discountPercent / 100)), 2),
                        'compare_at_price' => $originalPrice,
                        'discount_percent' => $discountPercent,
                    ]);

                    continue;
                }

                $product->update([
                    'price' => $originalPrice,
                    'compare_at_price' => null,
                    'discount_percent' => 0,
                ]);
            }

            return $products->count();
        });

        $redirectQuery = array_intersect_key(
            $request->query(),
            array_flip(['q', 'category_id', 'brand_id', 'status', 'page'])
        );
        $productLabel = $updatedCount === 1 ? 'product' : 'products';

        if ($validated['action'] === 'apply') {
            $formattedDiscount = rtrim(rtrim(number_format($discountPercent, 2, '.', ''), '0'), '.');
            $message = "Applied a {$formattedDiscount}% sale to {$updatedCount} selected {$productLabel}.";
        } else {
            $message = "Removed sales from {$updatedCount} selected {$productLabel}.";
        }

        return redirect()->route('products.index', $redirectQuery)->with('success', $message);
    }

    public function create()
    {
        return view('products.create', [
            'categories' => Category::where('active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'brands' => Brand::where('active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'fabrics' => Fabric::where('active', true)->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateProduct($request);
        $paths = $this->storeImages($request);
        $category = ! empty($data['category_id']) ? Category::find($data['category_id']) : null;

        Product::create($this->productData($request, $data, $paths, $category));

        return redirect()->route('products.index')->with('success', 'Product added successfully.');
    }

    public function edit(Product $product)
    {
        return view('products.edit', [
            'product' => $product->load(['categoryRelation', 'brand']),
            'categories' => Category::where('active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'brands' => Brand::where('active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'fabrics' => Fabric::where('active', true)->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function barcode(Product $product, Code128Barcode $barcodeGenerator): View|RedirectResponse
    {
        if (! $barcodeGenerator->supports($product->sku)) {
            return back()->with(
                'error',
                'This SKU contains characters unsupported by a Code 128 barcode. Edit it to use printable ASCII characters.'
            );
        }

        return view('products.barcode', [
            'product' => $product,
            'barcode' => $barcodeGenerator->toSvg($product->sku),
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $data = $this->validateProduct($request, $product);
        $paths = $product->media_paths ?? [];
        $category = ! empty($data['category_id']) ? Category::find($data['category_id']) : null;

        if ($request->hasFile('images')) {
            $paths = array_values(array_merge($paths, $this->storeImages($request)));
        }

        $product->update($this->productData($request, $data, $paths, $category, $product));

        return redirect()->route('products.index')->with('success', 'Product updated successfully.');
    }

    public function removeImage(Request $request, Product $product)
    {
        $data = $request->validate([
            'type' => ['required', 'in:media,url'],
            'value' => ['required', 'string', 'max:2048'],
        ]);

        if ($data['type'] === 'media') {
            $paths = array_values(array_filter(
                $product->media_paths ?? [],
                fn (string $path) => $path !== $data['value']
            ));

            if (in_array($data['value'], $product->media_paths ?? [], true)) {
                Storage::disk('public')->delete($data['value']);
            }

            $product->update(['media_paths' => $paths]);
        } else {
            $urls = array_values(array_filter(
                $product->image_urls ?? [],
                fn (string $url) => $url !== $data['value']
            ));

            $product->update(['image_urls' => $urls]);
        }

        return back()->with('success', 'Image removed successfully.');
    }

    public function destroy(Product $product)
    {
        foreach ($product->media_paths ?? [] as $path) {
            Storage::disk('public')->delete($path);
        }

        $product->delete();

        return back()->with('success', 'Product removed.');
    }

    private function validateProduct(Request $request, ?Product $product = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('products', 'slug')->ignore($product?->id)],
            'sku' => ['required', 'string', 'max:20', Rule::unique('products', 'sku')->ignore($product?->id)],
            'price' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'stock_quantity' => ['required', 'integer', 'min:0', 'max:100000'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'gender' => ['nullable', 'in:women,men'],
            'wear_type' => ['nullable', 'string', 'max:30'],
            'piece_count' => ['nullable', 'integer', 'min:1', 'max:10'],
            'included_pieces' => ['nullable', 'array', 'max:3'],
            'included_pieces.*' => ['string', 'in:kameez,dupatta,trouser', 'distinct'],
            'piece_lengths' => ['nullable', 'array:kameez,dupatta,trouser'],
            'piece_lengths.kameez' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'piece_lengths.dupatta' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'piece_lengths.trouser' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'kameez_fabric_id' => ['nullable', 'integer', 'exists:fabrics,id'],
            'trouser_fabric_id' => ['nullable', 'integer', 'exists:fabrics,id'],
            'dupatta_fabric_id' => ['nullable', 'integer', 'exists:fabrics,id'],
            'fabric' => ['nullable', 'string', 'max:100'],
            'season' => ['nullable', 'in:Summer,Winter'],
            'design_code' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:10000'],
            'image_urls' => ['nullable', 'string'],
            'images' => ['nullable', 'array', 'max:20'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
    }

    private function productData(
        Request $request,
        array $data,
        array $paths,
        ?Category $category,
        ?Product $product = null
    ): array {
        $includedPieces = array_values(array_unique($data['included_pieces'] ?? []));
        $pieceLengths = array_intersect_key(
            $data['piece_lengths'] ?? [],
            array_flip($includedPieces)
        );

        return [
            'name' => $data['name'],
            'slug' => ($data['slug'] ?? null) ?: Str::slug($data['name']),
            'sku' => $data['sku'],
            'price' => $data['price'],
            'currency' => strtoupper($data['currency']),
            'stock_quantity' => $data['stock_quantity'],
            'compare_at_price' => $data['compare_at_price'] ?? null,
            'discount_percent' => $data['discount_percent'] ?? 0,
            'category' => $category?->name ?: ($data['category'] ?? null),
            'category_id' => $data['category_id'] ?? null,
            'brand_id' => $data['brand_id'] ?? null,
            'gender' => $data['gender'] ?? null,
            'wear_type' => $data['wear_type'] ?? 'unstitched',
            'piece_count' => $includedPieces
                ? count($includedPieces)
                : ($data['piece_count'] ?? null),
            'included_pieces' => $includedPieces,
            'piece_lengths' => $pieceLengths,
            'kameez_fabric_id' => $data['kameez_fabric_id'] ?? null,
            'trouser_fabric_id' => $data['trouser_fabric_id'] ?? null,
            'dupatta_fabric_id' => $data['dupatta_fabric_id'] ?? null,
            'fabric' => $data['fabric'] ?? null,
            'season' => $data['season'] ?? null,
            'design_code' => $data['design_code'] ?? null,
            'description' => $data['description'] ?? null,
            'image_urls' => $this->imageUrls($data['image_urls'] ?? ''),
            'media_paths' => $paths,
            'active' => $request->boolean('active', $product?->active ?? true),
            'featured' => $request->boolean('featured'),
            'sort_order' => $data['sort_order'] ?? 0,
        ];
    }

    private function imageUrls(string $value): array
    {
        $urls = collect(preg_split('/\r?\n/', $value))
            ->map(fn ($url) => trim($url))
            ->filter()
            ->values()
            ->all();

        validator([
            'image_urls' => $urls,
        ], [
            'image_urls' => ['array', 'max:20'],
            'image_urls.*' => ['url', 'max:2048'],
        ])->validate();

        return $urls;
    }

    private function storeImages(Request $request): array
    {
        if (! $request->hasFile('images')) {
            return [];
        }

        Storage::disk('public')->makeDirectory('products');

        return collect($request->file('images'))
            ->filter(fn ($file) => $file->isValid())
            ->map(fn ($file) => $file->store('products', 'public'))
            ->values()
            ->all();
    }
}
