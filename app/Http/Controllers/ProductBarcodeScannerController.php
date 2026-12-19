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
        $images = array_map(
            fn (string $image): string => $product->imageUrl($image, 640),
            $product->images()
        );
        $recentSales = $product->orderItems()
            ->whereHas('order', fn ($query) => $query->where('status', 'delivered'))
            ->with('order:id,order_number,created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();
        $returnableItems = $product->orderItems()
            ->whereHas('order', fn ($query) => $query->where('status', 'delivered'))
            ->whereRaw('COALESCE(returned_quantity, 0) < quantity')
            ->with('order:id,order_number,created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();
        $salesHistory = $recentSales
            ->concat($returnableItems)
            ->unique('id')
            ->sortByDesc('id')
            ->values()
            ->map(function (OrderItem $item): array {
                $quantity = (int) $item->quantity;
                $returnedQuantity = max(0, (int) ($item->returned_quantity ?? 0));

                return [
                    'order_item_id' => $item->id,
                    'order_number' => $item->order->order_number,
                    'sold_at' => $item->created_at?->format('d M Y'),
                    'quantity' => $quantity,
                    'returned_quantity' => $returnedQuantity,
                    'remaining_quantity' => max(0, $quantity - $returnedQuantity),
                ];
            })
            ->values();
        $returnableSales = $returnableItems
            ->map(function (OrderItem $item): array {
                $quantity = (int) $item->quantity;
                $returnedQuantity = max(0, (int) ($item->returned_quantity ?? 0));

                return [
                    'order_item_id' => $item->id,
                    'order_number' => $item->order->order_number,
                    'sold_at' => $item->created_at?->format('d M Y'),
                    'remaining_quantity' => max(0, $quantity - $returnedQuantity),
                ];
            })
            ->values();

        return response()->json([
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'price' => $product->price,
                'currency' => $product->currency,
                'stock_quantity' => $product->stock_quantity,
                'images' => $images,
                'image_url' => $images[0] ?? null,
                'created_at' => $product->created_at?->format('d M Y'),
            ],
            'sales_history' => $salesHistory,
            'returnable_sales' => $returnableSales,
        ]);
    }
}
