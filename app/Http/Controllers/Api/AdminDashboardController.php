<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminDashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'stats' => [
                'revenue' => (float) Order::sum('grand_total'),
                'orders' => Order::count(),
                'customers' => User::where('role', 'customer')->count(),
                'products' => Product::count(),
                'pending_reviews' => Review::where('is_approved', false)->count(),
            ],
            'orders_by_status' => Order::query()
                ->select('status', DB::raw('count(*) as total'))
                ->groupBy('status')
                ->pluck('total', 'status'),
            'low_stock_products' => Product::with('inventories')
                ->whereHas('inventories', fn ($query) => $query->whereColumn('quantity', '<=', 'low_stock_threshold'))
                ->limit(10)
                ->get(),
            'latest_orders' => Order::with('user', 'items')->latest()->limit(8)->get(),
        ]);
    }
}
