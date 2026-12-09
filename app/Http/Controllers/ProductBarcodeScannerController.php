<?php

namespace App\Http\Controllers;

use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductBarcodeScannerController extends Controller
{
    public function index(): View
    {
        return view('products.scanner');
    }

    public function lookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:255'],
        ]);
        $product = Product::query()->where('sku', $validated['sku'])->firstOrFail();
        $image = $product->images()[0] ?? null;
        $salesHistory = $product->orderItems()
            ->whereHas('order', fn ($query) => $query->where('status', 'delivered'))
            ->with('order:id,order_number,created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (OrderItem $item): array => [
                'order_item_id' => $item->id,
                'order_number' => $item->order->order_number,
                'sold_at' => $item->created_at?->format('d M Y'),
                'quantity' => $item->quantity,
                'returned_quantity' => $item->returned_quantity,
                'remaining_quantity' => $item->quantity - $item->returned_quantity,
            ])
            ->values();
        $returnableSales = $product->orderItems()
            ->whereHas('order', fn ($query) => $query->where('status', 'delivered'))
            ->whereColumn('returned_quantity', '<', 'quantity')
            ->with('order:id,order_number,created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (OrderItem $item): array => [
                'order_item_id' => $item->id,
                'order_number' => $item->order->order_number,
                'sold_at' => $item->created_at?->format('d M Y'),
                'remaining_quantity' => $item->quantity - $item->returned_quantity,
            ])
            ->values();

        return response()->json([
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'price' => $product->price,
                'currency' => $product->currency,
                'stock_quantity' => $product->stock_quantity,
                'image_url' => $image ? $product->imageUrl($image, 640) : null,
                'created_at' => $product->created_at?->format('d M Y'),
            ],
            'sales_history' => $salesHistory,
            'returnable_sales' => $returnableSales,
        ]);
    }
}
