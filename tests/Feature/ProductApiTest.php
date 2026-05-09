<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required for isolated product API tests.');
        }

        parent::setUp();
    }

    public function test_product_crud_search_category_stock_and_image_flow(): void
    {
        $category = Category::factory()->create([
            'name' => 'Informática',
            'slug' => 'informatica',
        ]);

        $createResponse = $this->postJson('/api/products', [
            'name' => 'Produto Debug Completo',
            'price' => 149.90,
            'compare_price' => 199.90,
            'status' => 'active',
            'stock' => 12,
            'category_id' => $category->id,
            'image_url' => 'https://example.com/produto-debug.jpg',
        ]);

        $createResponse
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Produto Debug Completo')
            ->assertJsonPath('data.categories.0.id', $category->id)
            ->assertJsonPath('data.primary_image.path', 'https://example.com/produto-debug.jpg')
            ->assertJsonPath('data.inventories.0.quantity', 12);

        $productId = $createResponse->json('data.id');

        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'name' => 'Produto Debug Completo',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('category_product', [
            'product_id' => $productId,
            'category_id' => $category->id,
            'is_primary' => true,
        ]);
        $this->assertDatabaseHas('product_images', [
            'product_id' => $productId,
            'path' => 'https://example.com/produto-debug.jpg',
            'is_primary' => true,
        ]);
        $this->assertDatabaseHas('inventories', [
            'product_id' => $productId,
            'quantity' => 12,
            'warehouse' => 'main',
        ]);

        $this->getJson("/api/products/{$productId}")
            ->assertOk()
            ->assertJsonPath('id', $productId)
            ->assertJsonPath('categories.0.slug', 'informatica');

        $this->getJson('/api/products/search/Debug')
            ->assertOk()
            ->assertJsonPath('data.0.id', $productId);

        $this->putJson("/api/products/{$productId}", [
            'name' => 'Produto Debug Atualizado',
            'price' => 129.90,
            'stock' => 5,
            'category_ids' => [$category->id],
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Produto Debug Atualizado')
            ->assertJsonPath('data.inventories.0.quantity', 5);

        $this->deleteJson("/api/products/{$productId}")
            ->assertOk()
            ->assertJsonPath('message', 'Product deleted.');

        $this->assertSoftDeleted('products', ['id' => $productId]);
    }

    public function test_product_validation_returns_bad_request_json(): void
    {
        $this->postJson('/api/products', [
            'name' => '',
            'price' => -1,
            'status' => 'invalid',
        ])
            ->assertBadRequest()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['message', 'errors']);
    }

    public function test_storage_paths_are_serialized_as_absolute_urls(): void
    {
        config(['app.url' => 'http://localhost:8000']);

        $product = Product::factory()->create();
        ProductImage::create([
            'product_id' => $product->id,
            'path' => '/storage/products/debug.jpg',
            'position' => 1,
            'is_primary' => true,
        ]);

        $this->getJson("/api/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('images.0.path', 'http://localhost:8000/storage/products/debug.jpg');
    }
}
