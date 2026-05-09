<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WishlistItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(
            WishlistItem::with('product.primaryImage')
                ->where('user_id', $request->user()?->id)
                ->latest()
                ->get()
        );
    }

    public function toggle(Request $request): JsonResponse
    {
        $data = $request->validate(['product_id' => ['required', 'exists:products,id']]);
        $userId = $request->user()?->id;

        $existing = WishlistItem::where('user_id', $userId)->where('product_id', $data['product_id'])->first();
        if ($existing) {
            $existing->delete();
            return response()->json(['favorited' => false]);
        }

        WishlistItem::create(['user_id' => $userId, 'product_id' => $data['product_id']]);

        return response()->json(['favorited' => true], 201);
    }
}
