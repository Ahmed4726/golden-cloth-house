<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Fabric;
use App\Models\HomepageSlide;
use App\Models\Order;
use App\Models\Product;
use App\Models\SocialConnection;
use App\Models\SocialPost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MobileAdminController extends Controller
{
    public function dashboard(): JsonResponse
    {
        return response()->json([
            'stats' => [
                'connections' => SocialConnection::where('active', true)->count(),
                'drafts' => SocialPost::where('status', 'draft')->count(),
                'scheduled' => SocialPost::where('status', 'scheduled')->count(),
                'published' => SocialPost::where('status', 'published')->count(),
                'products' => Product::where('active', true)->count(),
                'orders' => Order::count(),
                'pending_orders' => Order::whereIn('status', ['pending', 'confirmed', 'processing'])->count(),
                'revenue' => Order::where('status', '!=', 'cancelled')->sum('total'),
            ],
            'recent_orders' => Order::query()
                ->latest()
                ->limit(8)
                ->get()
                ->map(fn (Order $order): array => $this->orderSummary($order)),
        ]);
    }

    public function updateProduct(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'sku' => ['sometimes', 'required', 'string', 'max:20', Rule::unique('products', 'sku')->ignore($product->id)],
            'price' => ['sometimes', 'required', 'numeric', 'min:0'],
            'currency' => ['sometimes', 'required', 'string', 'size:3'],
            'stock_quantity' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000'],
            'compare_at_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'category' => ['sometimes', 'nullable', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'active' => ['sometimes', 'boolean'],
            'featured' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('currency', $validated)) {
            $validated['currency'] = strtoupper($validated['currency']);
        }

        $product->update($validated);

        return response()->json([
            'message' => 'Product updated successfully.',
            'product' => $this->productSummary($product->fresh()),
        ]);
    }

    public function orders(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,confirmed,processing,shipped,delivered,cancelled'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($filters['q'] ?? '');

        $orders = Order::query()
            ->with('items')
            ->latest()
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('order_number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%");
                });
            })
            ->paginate(25);

        return response()->json([
            'data' => $orders->getCollection()
                ->map(fn (Order $order): array => $this->orderSummary($order, true)),
            'current_page' => $orders->currentPage(),
            'last_page' => $orders->lastPage(),
            'total' => $orders->total(),
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $search = trim($filters['q'] ?? '');
        $products = Product::query()
            ->latest()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%");
                });
            })
            ->paginate(30);

        return response()->json([
            'data' => $products->getCollection()->map(fn (Product $product): array => $this->productSummary($product)),
            'current_page' => $products->currentPage(),
            'last_page' => $products->lastPage(),
            'total' => $products->total(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function productSummary(Product $product): array
    {
        $images = $product->images();

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'price' => $product->price,
            'compare_at_price' => $product->compare_at_price,
            'currency' => $product->currency,
            'stock_quantity' => $product->stock_quantity,
            'category' => $product->category,
            'description' => $product->description,
            'featured' => (bool) $product->featured,
            'active' => (bool) $product->active,
            'image_url' => $images ? url($product->imageUrl($images[0], 640)) : null,
        ];
    }

    public function customers(Request $request): JsonResponse
    {
        $search = trim($request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ])['q'] ?? '');

        $customers = Customer::query()
            ->withCount('orders')
            ->latest()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_email', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%");
                });
            })
            ->limit(100)
            ->get(['id', 'customer_name', 'customer_email', 'customer_phone', 'created_at']);

        return response()->json(['data' => $customers]);
    }

    public function managementData(): JsonResponse
    {
        return response()->json([
            'categories' => Category::query()->orderBy('sort_order')->orderBy('name')->get(),
            'brands' => Brand::query()->orderBy('sort_order')->orderBy('name')->get([
                'id', 'name', 'slug', 'description', 'logo_path', 'active', 'sort_order',
            ]),
            'fabrics' => Fabric::query()->orderBy('sort_order')->orderBy('name')->get(),
            'coupons' => Coupon::query()->latest()->limit(100)->get([
                'id', 'code', 'discount_type', 'discount_value', 'minimum_order_amount',
                'max_redemptions', 'per_customer_limit', 'usage_count', 'starts_at',
                'expires_at', 'active',
            ]),
            'homepage_slides' => HomepageSlide::query()->orderBy('sort_order')->get(),
            'social_connections' => SocialConnection::query()->latest()->get([
                'id', 'provider', 'name', 'external_id', 'active', 'status', 'last_error',
            ]),
            'social_posts' => SocialPost::query()->latest()->limit(100)->get([
                'id', 'product_id', 'title', 'caption', 'media_type', 'status',
                'scheduled_at', 'published_at', 'created_at',
            ]),
        ]);
    }

    private function orderSummary(Order $order, bool $includeItems = false): array
    {
        $summary = [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'total' => $order->total,
            'currency' => $order->currency,
            'created_at' => $order->created_at?->toIso8601String(),
        ];

        if ($includeItems) {
            $summary['payment_method'] = $order->payment_method;
            $summary['payment_status'] = $order->payment_status;
            $summary['shipping_address'] = $order->shipping_address;
            $summary['shipping_city'] = $order->shipping_city;
            $summary['shipping_area'] = $order->shipping_area;
            $summary['customer_note'] = $order->customer_note;
            $summary['admin_note'] = $order->admin_note;
            $summary['items'] = $order->items->map(fn ($item): array => [
                'id' => $item->id,
                'name' => $item->product_name,
                'sku' => $item->sku,
                'quantity' => $item->quantity,
                'returned_quantity' => $item->returned_quantity,
                'unit_price' => $item->unit_price,
                'line_total' => $item->line_total,
                'image_url' => $item->image_url,
            ])->all();
        }

        return $summary;
    }
}
