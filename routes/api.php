<?php

use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\CouponController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\WishlistController;
use Illuminate\Support\Facades\Route;

Route::get('products/search/{query}', [ProductController::class, 'search']);
Route::apiResource('products', ProductController::class)->names('public.products');

Route::prefix('v1')->group(function () {
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/login', [AuthController::class, 'login']);

    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('products', [ProductController::class, 'index']);
    Route::get('products/search/{query}', [ProductController::class, 'search']);
    Route::get('products/{product}', [ProductController::class, 'show']);

    Route::middleware('api.token.optional')->group(function () {
        Route::get('cart', [CartController::class, 'show']);
        Route::post('cart/items', [CartController::class, 'add']);
        Route::delete('cart/items/{itemId}', [CartController::class, 'remove']);
        Route::post('checkout/quote', [CheckoutController::class, 'quote']);
    });

    Route::middleware('api.token')->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('wishlist', [WishlistController::class, 'index']);
        Route::post('wishlist/toggle', [WishlistController::class, 'toggle']);

        Route::get('orders', [OrderController::class, 'index']);
        Route::get('orders/{order}', [OrderController::class, 'show']);
        Route::patch('orders/{order}/status', [OrderController::class, 'updateStatus']);
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel']);
        Route::post('orders/{order}/refund', [OrderController::class, 'refund'])->middleware('role:admin,manager');

        Route::post('checkout', [CheckoutController::class, 'store']);

        Route::post('reviews', [ReviewController::class, 'store']);
    });
    Route::post('analytics/events', [AnalyticsController::class, 'store']);

    Route::prefix('admin')->middleware(['api.token', 'admin'])->group(function () {
        Route::get('dashboard', AdminDashboardController::class);
        Route::apiResource('products', ProductController::class)->except(['index', 'show']);
        Route::apiResource('coupons', CouponController::class)->only(['index', 'store']);
        Route::get('orders', [OrderController::class, 'index']);
        Route::get('orders/{order}', [OrderController::class, 'show']);
        Route::patch('orders/{order}/status', [OrderController::class, 'updateStatus']);
        Route::post('orders/{order}/refund', [OrderController::class, 'refund']);
    });
});
