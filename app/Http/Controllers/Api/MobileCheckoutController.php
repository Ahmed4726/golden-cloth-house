<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\NewOrderReceivedMail;
use App\Mail\OrderPlacedMail;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Services\CouponService;
use App\Services\CustomerResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MobileCheckoutController extends Controller
{
    public function store(Request $request, CustomerResolver $customers, CouponService $coupons): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['required', 'string', 'max:40'],
            'customer_email' => ['nullable', 'email', 'max:190'],
            'shipping_address' => ['required', 'string', 'max:500'],
            'shipping_city' => ['required', 'string', 'max:120'],
            'shipping_area' => ['nullable', 'string', 'max:160'],
            'customer_note' => ['nullable', 'string', 'max:1000'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
        ]);

        if (! config('store.cod_enabled')) {
            throw ValidationException::withMessages([
                'payment' => 'Cash on Delivery is currently unavailable.',
            ]);
        }

        $order = DB::transaction(function () use ($data, $customers, $coupons): Order {
            $productIds = collect($data['items'])->pluck('product_id')->map(fn ($id): int => (int) $id);
            $products = Product::query()
                ->whereKey($productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== $productIds->count()) {
                throw ValidationException::withMessages([
                    'items' => 'One or more products are no longer available.',
                ]);
            }

            $currency = config('store.currency');
            $subtotal = 0.0;
            $lines = [];

            foreach ($data['items'] as $item) {
                $product = $products->get((int) $item['product_id']);
                $quantity = (int) $item['quantity'];

                if (! $product->active || $product->stock_quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => $product->name.' is unavailable in the requested quantity.',
                    ]);
                }

                if ($product->currency !== $currency) {
                    throw ValidationException::withMessages([
                        'items' => 'The cart contains products with incompatible currencies.',
                    ]);
                }

                $unitPrice = (float) $product->price;
                $lineTotal = round($unitPrice * $quantity, 2);
                $subtotal = round($subtotal + $lineTotal, 2);
                $lines[] = compact('product', 'quantity', 'unitPrice', 'lineTotal');
            }

            $customer = $customers->resolve($data, lockForUpdate: true);
            $coupon = null;
            $discount = 0.0;

            if (! empty($data['coupon_code'])) {
                $coupon = Coupon::query()
                    ->where('code', mb_strtoupper(trim($data['coupon_code'])))
                    ->lockForUpdate()
                    ->first();

                if (! $coupon) {
                    $coupon = $coupons->findByCode($data['coupon_code']);
                }

                $discount = $coupons->discountFor($coupon, $subtotal, $customer);
                $coupon->increment('usage_count');
            }

            $shipping = $subtotal > 0 && $subtotal < (float) config('store.free_shipping_threshold')
                ? (float) config('store.shipping_fee')
                : 0.0;
            $order = Order::create([
                'order_number' => $this->orderNumber(),
                'customer_id' => $customer?->id,
                'status' => 'pending',
                'payment_method' => 'cod',
                'payment_status' => 'unpaid',
                'currency' => $currency,
                'subtotal' => $subtotal,
                'shipping_amount' => $shipping,
                'discount_amount' => $discount,
                'total' => round($subtotal - $discount + $shipping, 2),
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'customer_email' => $data['customer_email'] ?? null,
                'shipping_address' => $data['shipping_address'],
                'shipping_city' => $data['shipping_city'],
                'shipping_area' => $data['shipping_area'] ?? null,
                'customer_note' => $data['customer_note'] ?? null,
            ]);

            foreach ($lines as $line) {
                $product = $line['product'];
                $image = $product->images()[0] ?? null;

                $order->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unitPrice'],
                    'line_total' => $line['lineTotal'],
                    'image_url' => $image && str_starts_with($image, 'http')
                        ? $image
                        : ($image ? asset('storage/'.$image) : null),
                ]);

                $product->decrement('stock_quantity', $line['quantity']);
            }

            return $order->load('items');
        });

        if ($order->customer_email) {
            Mail::to($order->customer_email)->queue(new OrderPlacedMail($order));
        }

        if ($adminEmail = config('store.contact_email')) {
            Mail::to($adminEmail)->queue(new NewOrderReceivedMail($order));
        }

        return response()->json([
            'message' => 'Your order has been placed.',
            'order_number' => $order->order_number,
            'status' => $order->status,
            'subtotal' => $order->subtotal,
            'shipping_amount' => $order->shipping_amount,
            'discount_amount' => $order->discount_amount,
            'total' => $order->total,
            'currency' => $order->currency,
        ], 201);
    }

    private function orderNumber(): string
    {
        do {
            $number = 'GCH-'.now()->format('ymd').'-'.Str::upper(Str::random(6));
        } while (Order::query()->where('order_number', $number)->exists());

        return $number;
    }
}
