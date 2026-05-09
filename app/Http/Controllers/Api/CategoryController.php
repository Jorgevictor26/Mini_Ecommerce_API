<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(
            Category::with(['children', 'products.primaryImage'])
                ->whereNull('parent_id')
                ->orderBy('position')
                ->get()
        );
    }
}
