<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $products = Product::query()
            ->with(['brand', 'categories', 'primaryImage', 'inventories'])
            ->when($request->search, function ($query, string $search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhereHas('categories', fn ($category) => $category->where('name', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%"));
                });
            })
            ->when($request->category, fn ($query, string $slug) => $query->whereHas('categories', fn ($category) => $category->where('slug', $slug)))
            ->when($request->filled('brand_id'), fn ($query) => $query->where('brand_id', $request->integer('brand_id')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('min_price'), fn ($query) => $query->where('price', '>=', $request->float('min_price')))
            ->when($request->filled('max_price'), fn ($query) => $query->where('price', '<=', $request->float('max_price')))
            ->when($request->filled('is_featured'), fn ($query) => $query->where('is_featured', $request->boolean('is_featured')))
            ->when($request->filled('is_new'), fn ($query) => $query->where('is_new', $request->boolean('is_new')))
            ->when($request->boolean('low_stock'), fn ($query) => $query->whereHas('inventories', fn ($inventory) => $inventory->whereColumn('quantity', '<=', 'low_stock_threshold')))
            ->when($request->filled('sort'), function ($query) use ($request) {
                match ($request->string('sort')->toString()) {
                    'price_asc' => $query->orderBy('price'),
                    'price_desc' => $query->orderByDesc('price'),
                    'name_asc' => $query->orderBy('name'),
                    'oldest' => $query->oldest(),
                    default => $query->latest(),
                };
            }, fn ($query) => $query->latest())
            ->paginate(min($request->integer('per_page', 12), 100));

        return response()->json($products);
    }

    public function show(string $product): JsonResponse
    {
        $product = Product::query()
            ->when(is_numeric($product), fn ($query) => $query->where('id', $product))
            ->when(! is_numeric($product), fn ($query) => $query->where('slug', $product))
            ->firstOrFail();

        return response()->json($product->load(['brand', 'categories', 'images', 'variants', 'inventories', 'reviews.user']));
    }

    public function search(string $query, Request $request): JsonResponse
    {
        $request->merge(['search' => $query]);

        return $this->index($request);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateProduct($request);
        $categoryIds = $this->categoryIds($data);

        try {
            $product = DB::transaction(function () use ($request, $data, $categoryIds) {
                $payload = collect($data)->except(['category_id', 'category_ids', 'image', 'images', 'image_url', 'image_urls', 'primary_image_index', 'stock'])->all();
                $payload['slug'] = $payload['slug'] ?? Str::slug($payload['name']).'-'.Str::lower(Str::random(5));
                $payload['sku'] = $payload['sku'] ?? 'MS-'.Str::upper(Str::random(8));
                $payload['status'] = $payload['status'] ?? 'active';

                $product = Product::create($payload);
                $product->categories()->sync($this->categorySyncPayload($categoryIds));
                $this->syncUploadedImages($request, $product, $data['primary_image_index'] ?? 0);
                $this->syncInventory($product, $data['stock'] ?? 0);

                return $product;
            });
        } catch (Throwable $exception) {
            Log::error('Product creation failed.', [
                'message' => $exception->getMessage(),
                'payload' => $request->except(['image', 'images']),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erro ao criar produto.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Product created successfully',
            'data' => $product->load(['brand', 'categories', 'primaryImage', 'images', 'inventories']),
        ], 201);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $data = $this->validateProduct($request, $product);
        $categoryIds = $this->categoryIds($data);

        try {
            DB::transaction(function () use ($request, $product, $data, $categoryIds) {
                $product->update(collect($data)->except(['category_id', 'category_ids', 'image', 'images', 'image_url', 'image_urls', 'primary_image_index', 'stock'])->all());

                if (array_key_exists('category_id', $data) || array_key_exists('category_ids', $data)) {
                    $product->categories()->sync($this->categorySyncPayload($categoryIds));
                }

                $this->syncUploadedImages($request, $product, $data['primary_image_index'] ?? null);

                if (array_key_exists('stock', $data)) {
                    $this->syncInventory($product, $data['stock']);
                }
            });
        } catch (Throwable $exception) {
            Log::error('Product update failed.', [
                'message' => $exception->getMessage(),
                'product_id' => $product->id,
                'payload' => $request->except(['image', 'images']),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erro ao atualizar produto.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Product updated successfully',
            'data' => $product->refresh()->load(['brand', 'categories', 'primaryImage', 'images', 'inventories']),
        ]);
    }

    public function destroy(string $product): JsonResponse
    {
        $product = Product::withTrashed()->find($product);

        if (! $product || $product->trashed()) {
            return response()->json([
                'success' => true,
                'message' => 'Produto removido com sucesso.',
            ]);
        }

        try {
            DB::transaction(function () use ($product) {
                DB::table('category_product')->where('product_id', $product->id)->delete();
                DB::table('product_promotion')->where('product_id', $product->id)->delete();
                DB::table('wishlist_items')->where('product_id', $product->id)->delete();
                DB::table('cart_items')->where('product_id', $product->id)->delete();
                DB::table('product_images')->where('product_id', $product->id)->delete();
                DB::table('inventories')->where('product_id', $product->id)->delete();
                DB::table('product_variants')->where('product_id', $product->id)->update([
                    'deleted_at' => now(),
                    'updated_at' => now(),
                ]);

                $product->delete();
            });
        } catch (Throwable $exception) {
            Log::error('Product deletion failed.', [
                'message' => $exception->getMessage(),
                'product_id' => $product->id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erro ao remover produto.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Produto removido com sucesso.',
        ]);
    }

    private function syncUploadedImages(Request $request, Product $product, ?int $primaryIndex): void
    {
        $created = collect();

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('products', 'public');
            $created->push(ProductImage::create([
                'product_id' => $product->id,
                'path' => Storage::disk('public')->url($path),
                'alt_text' => $product->name,
                'position' => (int) ProductImage::where('product_id', $product->id)->max('position') + 1,
                'is_primary' => false,
            ]));
        } elseif ($request->filled('image')) {
            $created->push(ProductImage::create([
                'product_id' => $product->id,
                'path' => $request->input('image'),
                'alt_text' => $product->name,
                'position' => (int) ProductImage::where('product_id', $product->id)->max('position') + 1,
                'is_primary' => false,
            ]));
        }

        foreach ($request->file('images', []) as $index => $image) {
            $path = $image->store('products', 'public');
            $created->push(ProductImage::create([
                'product_id' => $product->id,
                'path' => Storage::disk('public')->url($path),
                'alt_text' => $request->input("image_alt_texts.{$index}", $product->name),
                'position' => (int) ProductImage::where('product_id', $product->id)->max('position') + 1,
                'is_primary' => false,
            ]));
        }

        if ($request->filled('image_url')) {
            $created->push(ProductImage::create([
                'product_id' => $product->id,
                'path' => $request->input('image_url'),
                'alt_text' => $product->name,
                'position' => (int) ProductImage::where('product_id', $product->id)->max('position') + 1,
                'is_primary' => false,
            ]));
        }

        foreach ($request->input('image_urls', []) as $index => $url) {
            $created->push(ProductImage::create([
                'product_id' => $product->id,
                'path' => $url,
                'alt_text' => $request->input("image_alt_texts.{$index}", $product->name),
                'position' => (int) ProductImage::where('product_id', $product->id)->max('position') + 1,
                'is_primary' => false,
            ]));
        }

        if ($created->isEmpty()) {
            return;
        }

        $primary = $created->get($primaryIndex ?? 0) ?? $created->first();

        ProductImage::where('product_id', $product->id)->update(['is_primary' => false]);
        $primary->update(['is_primary' => true]);
    }

    private function syncInventory(Product $product, int $stock): void
    {
        Inventory::updateOrCreate(
            [
                'product_id' => $product->id,
                'product_variant_id' => null,
                'warehouse' => 'main',
            ],
            [
                'quantity' => $stock,
                'reserved_quantity' => 0,
                'low_stock_threshold' => 5,
            ]
        );
    }

    private function validateProduct(Request $request, ?Product $product = null): array
    {
        $productId = $product?->id;
        $data = $request->all();

        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image');
        }

        if ($request->hasFile('images')) {
            $data['images'] = $request->file('images');
        }

        $rules = [
            'brand_id' => ['nullable', 'exists:brands,id'],
            'name' => [$product ? 'sometimes' : 'required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('products', 'slug')->ignore($productId)],
            'sku' => ['nullable', 'string', 'max:255', Rule::unique('products', 'sku')->ignore($productId)],
            'short_description' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
            'price' => [$product ? 'sometimes' : 'required', 'numeric', 'min:0'],
            'compare_price' => ['nullable', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'status' => ['nullable', Rule::in(array_map(fn (ProductStatus $status) => $status->value, ProductStatus::cases()))],
            'is_featured' => ['sometimes', 'boolean'],
            'is_new' => ['sometimes', 'boolean'],
            'is_digital' => ['sometimes', 'boolean'],
            'stock' => ['nullable', 'integer', 'min:0'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'exists:categories,id'],
            'image' => $request->hasFile('image') ? ['nullable', 'file', 'image', 'max:4096'] : ['nullable', 'url', 'max:2048'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'images' => ['nullable', 'array', 'max:8'],
            'images.*' => ['file', 'image', 'max:4096'],
            'image_urls' => ['nullable', 'array', 'max:8'],
            'image_urls.*' => ['url', 'max:2048'],
            'primary_image_index' => ['nullable', 'integer', 'min:0'],
        ];

        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Invalid product data.',
                'errors' => $validator->errors(),
            ], 400));
        }

        return $validator->validated();
    }

    private function categoryIds(array $data): array
    {
        return collect($data['category_ids'] ?? [])
            ->when(isset($data['category_id']), fn ($ids) => $ids->push($data['category_id']))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function categorySyncPayload(array $categoryIds): array
    {
        return collect($categoryIds)
            ->mapWithKeys(fn ($categoryId, int $index) => [(int) $categoryId => ['is_primary' => $index === 0]])
            ->all();
    }
}
