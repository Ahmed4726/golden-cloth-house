<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\CustomerResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,confirmed,processing,shipped,delivered,cancelled'],
        ]);
        $search = trim($filters['q'] ?? '');

        $orders = Order::latest()
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('order_number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('customer_phone', 'like', "%{$search}%");
                });
            })
            ->paginate(25)
            ->withQueryString();

        return view('orders.index', compact('orders'));
    }

    public function show(Order $order)
    {
        $order->load('items.product', 'customer');

        return view('orders.show', compact('order'));
    }

    public function createSale(Product $product): View
    {
        return view('orders.create-sale', compact('product'));
    }

    public function storeSale(Request $request, Product $product, CustomerResolver $customers): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'customer_email' => ['nullable', 'email', 'max:190'],
            'shipping_address' => ['nullable', 'string', 'max:500'],
            'shipping_city' => ['nullable', 'string', 'max:120'],
            'shipping_area' => ['nullable', 'string', 'max:160'],
            'customer_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $order = DB::transaction(function () use ($data, $product, $customers) {
            $soldProduct = Product::query()
                ->whereKey($product->id)
                ->lockForUpdate()
                ->firstOrFail();
            $quantity = (int) $data['quantity'];

            if ($soldProduct->stock_quantity < $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'Only '.$soldProduct->stock_quantity.' item(s) are currently in stock.',
                ]);
            }

            $unitPrice = (float) $soldProduct->price;
            $lineTotal = round($unitPrice * $quantity, 2);
            $now = now();
            $customer = $customers->resolve($data);
            $order = Order::create([
                'order_number' => $this->inStoreOrderNumber(),
                'customer_id' => $customer?->id,
                'status' => 'delivered',
                'payment_method' => 'cash',
                'payment_status' => 'paid',
                'currency' => $soldProduct->currency,
                'subtotal' => $lineTotal,
                'shipping_amount' => 0,
                'discount_amount' => 0,
                'total' => $lineTotal,
                'customer_name' => $data['customer_name'] ?? null,
                'customer_phone' => $data['customer_phone'] ?? null,
                'customer_email' => $data['customer_email'] ?? null,
                'shipping_address' => $data['shipping_address'] ?? null,
                'shipping_city' => $data['shipping_city'] ?? null,
                'shipping_area' => $data['shipping_area'] ?? null,
                'customer_note' => $data['customer_note'] ?? null,
                'delivered_at' => $now,
            ]);

            $image = $soldProduct->images()[0] ?? null;
            $order->items()->create([
                'product_id' => $soldProduct->id,
                'product_name' => $soldProduct->name,
                'sku' => $soldProduct->sku,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
                'image_url' => $image && str_starts_with($image, 'http')
                    ? $image
                    : ($image ? asset('storage/'.$image) : null),
            ]);

            $soldProduct->decrement('stock_quantity', $quantity);

            return $order;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Sale recorded and stock updated.',
                'order_number' => $order->order_number,
                'stock_quantity' => $product->fresh()->stock_quantity,
            ], 201);
        }

        return redirect()
            ->route('orders.show', $order)
            ->with('success', 'In-store sale recorded and stock updated.');
    }

    public function returnSale(Request $request, OrderItem $orderItem): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $return = DB::transaction(function () use ($data, $orderItem): array {
            $item = OrderItem::query()
                ->whereKey($orderItem->id)
                ->lockForUpdate()
                ->firstOrFail();
            $order = Order::query()
                ->whereKey($item->order_id)
                ->lockForUpdate()
                ->firstOrFail();
            $product = Product::query()
                ->whereKey($item->product_id)
                ->lockForUpdate()
                ->first();

            if (! $product || $order->status !== 'delivered') {
                throw ValidationException::withMessages([
                    'quantity' => 'Only items from delivered orders can be returned.',
                ]);
            }

            $quantity = (int) $data['quantity'];
            $returnedQuantity = (int) ($item->returned_quantity ?? 0);
            $remainingQuantity = $item->quantity - $returnedQuantity;

            if ($quantity > $remainingQuantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'This sale does not have enough items left to return.',
                ]);
            }

            $item->returned_quantity = $returnedQuantity + $quantity;
            $item->save();
            $product->increment('stock_quantity', $quantity);

            return [
                'order_number' => $order->order_number,
                'remaining_quantity' => $remainingQuantity - $quantity,
                'stock_quantity' => $product->stock_quantity,
            ];
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Return recorded and stock updated.',
                ...$return,
            ]);
        }

        return back()->with('success', 'Return recorded and stock updated.');
    }

    public function storeBulkSale(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'product_ids' => ['required', 'array', 'min:1', 'max:100'],
            'product_ids.*' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'quantities' => ['required', 'array'],
            'quantities.*' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        foreach ($data['product_ids'] as $productId) {
            if (! array_key_exists($productId, $data['quantities'])) {
                throw ValidationException::withMessages([
                    'quantities.'.$productId => 'Enter a quantity for each selected product.',
                ]);
            }
        }

        $order = DB::transaction(function () use ($data): Order {
            $products = Product::query()
                ->whereKey($data['product_ids'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== count($data['product_ids'])) {
                throw ValidationException::withMessages([
                    'product_ids' => 'One or more selected products are no longer available.',
                ]);
            }

            $currency = $products->first()->currency;
            $subtotal = 0.0;
            $items = [];

            foreach ($data['product_ids'] as $productId) {
                $product = $products->get($productId);
                $quantity = (int) $data['quantities'][$productId];

                if ($product->stock_quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'quantities.'.$productId => 'Only '.$product->stock_quantity.' item(s) are currently in stock.',
                    ]);
                }

                if ($product->currency !== $currency) {
                    throw ValidationException::withMessages([
                        'product_ids' => 'Selected products must use the same currency.',
                    ]);
                }

                $unitPrice = (float) $product->price;
                $lineTotal = round($unitPrice * $quantity, 2);
                $subtotal = round($subtotal + $lineTotal, 2);
                $image = $product->images()[0] ?? null;

                $items[] = [
                    'product' => $product,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                    'image_url' => $image && str_starts_with($image, 'http')
                        ? $image
                        : ($image ? asset('storage/'.$image) : null),
                ];
            }

            $order = Order::create([
                'order_number' => $this->inStoreOrderNumber(),
                'status' => 'delivered',
                'payment_method' => 'cash',
                'payment_status' => 'paid',
                'currency' => $currency,
                'subtotal' => $subtotal,
                'shipping_amount' => 0,
                'discount_amount' => 0,
                'total' => $subtotal,
                'delivered_at' => now(),
            ]);

            foreach ($items as $item) {
                $product = $item['product'];
                unset($item['product']);

                $order->items()->create($item);
                $product->decrement('stock_quantity', $item['quantity']);
            }

            return $order;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Bulk in-store sale recorded and stock updated.',
                'order_number' => $order->order_number,
            ], 201);
        }

        return redirect()
            ->route('orders.show', $order)
            ->with('success', 'Bulk in-store sale recorded and stock updated.');
    }

    public function update(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:pending,confirmed,processing,shipped,delivered,cancelled'],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($order, $data) {
            $previous = $order->status;
            $next = $data['status'];

            if ($previous !== 'cancelled' && $next === 'cancelled') {
                foreach ($order->items()->with('product')->get() as $item) {
                    if ($item->product) {
                        $item->product->increment('stock_quantity', $item->quantity - $item->returned_quantity);
                    }
                }
            }

            if ($previous === 'cancelled' && $next !== 'cancelled') {
                foreach ($order->items()->with('product')->get() as $item) {
                    $remainingQuantity = $item->quantity - $item->returned_quantity;

                    if (! $item->product || $item->product->stock_quantity < $remainingQuantity) {
                        abort(422, 'This order cannot be reopened because stock is insufficient.');
                    }
                }

                foreach ($order->items()->with('product')->get() as $item) {
                    $item->product->decrement('stock_quantity', $item->quantity - $item->returned_quantity);
                }
            }

            $timestamps = [];
            if ($next === 'confirmed' && ! $order->confirmed_at) {
                $timestamps['confirmed_at'] = now();
            }
            if ($next === 'shipped') {
                $timestamps['shipped_at'] = $order->shipped_at ?: now();
            }
            if ($next === 'delivered') {
                $timestamps['delivered_at'] = $order->delivered_at ?: now();
            }

            $order->update([
                'status' => $next,
                'admin_note' => $data['admin_note'] ?? null,
                ...$timestamps,
            ]);
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Order updated successfully.',
                'order' => $order->fresh(),
            ]);
        }

        return back()->with('success', 'Order updated successfully.');
    }

    private function inStoreOrderNumber(): string
    {
        do {
            $number = 'GCH-POS-'.now()->format('ymd').'-'.Str::upper(Str::random(6));
        } while (Order::where('order_number', $number)->exists());

        return $number;
    }
}
