<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProductImagesTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): array
    {
        $admin = User::create([
            'employee_code' => 'NV-IMAGE',
            'username' => 'admin-image',
            'password_hash' => Hash::make('12345678'),
            'full_name' => 'Admin Image',
            'email' => 'admin-image@sims.vn',
            'phone' => null,
            'role' => 'ADMIN',
            'work_shift' => 'Ca test',
            'is_active' => true,
        ]);

        $category = Category::create([
            'name' => 'Danh mục ảnh',
            'slug' => 'danh-muc-anh',
            'description' => null,
            'created_by' => $admin->id,
        ]);

        return [$admin, $category];
    }

    private function productData(int $categoryId, array $overrides = []): array
    {
        return array_merge([
            'sku_code' => 'IMG-001',
            'name' => 'Sản phẩm ảnh',
            'category_id' => $categoryId,
            'unit' => 'Cái',
            'cost_price' => 10000,
            'selling_price' => 15000,
            'safety_stock' => 5,
            'shelf_location' => 'A1',
            'image_urls' => '',
        ], $overrides);
    }

    public function test_create_product_persists_multiple_image_urls_and_zero_stock(): void
    {
        [$admin, $category] = $this->createAdmin();

        $this->actingAs($admin)
            ->post('/products', $this->productData($category->id, [
                'image_urls' => 'https://example.com/one.jpg, https://example.com/two.jpg',
            ]))
            ->assertRedirect('/products');

        $product = Product::where('sku_code', 'IMG-001')->firstOrFail();

        $this->assertSame([
            'https://example.com/one.jpg',
            'https://example.com/two.jpg',
        ], $product->images_json);
        $this->assertSame('https://example.com/one.jpg', $product->image_url);
        $this->assertSame($product->images_json, $product->imageUrls());
        $this->assertDatabaseHas('inventories', [
            'product_id' => $product->id,
            'current_stock' => 0,
        ]);
        $this->actingAs($admin)->get('/products')
            ->assertOk()
            ->assertSee('https://example.com/one.jpg')
            ->assertSee('product-placeholder.svg')
            ->assertSee('+1');
    }

    public function test_update_product_replaces_image_urls(): void
    {
        [$admin, $category] = $this->createAdmin();
        $product = Product::create([
            'sku_code' => 'IMG-UPDATE',
            'name' => 'Sản phẩm ảnh',
            'category_id' => $category->id,
            'unit' => 'Cái',
            'cost_price' => 10000,
            'selling_price' => 15000,
            'images_json' => ['https://example.com/old.jpg'],
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->put('/products/'.$product->id, $this->productData($category->id, [
                'sku_code' => 'IMG-UPDATE',
                'image_urls' => 'https://example.com/new.jpg',
            ]))
            ->assertRedirect('/products');

        $this->assertSame(['https://example.com/new.jpg'], $product->fresh()->images_json);
    }

    public function test_update_product_can_clear_legacy_image_urls(): void
    {
        [$admin, $category] = $this->createAdmin();
        $product = Product::create([
            'sku_code' => 'IMG-CLEAR',
            'name' => 'Sản phẩm ảnh',
            'category_id' => $category->id,
            'unit' => 'Cái',
            'cost_price' => 10000,
            'selling_price' => 15000,
            'image_url' => 'https://example.com/old.jpg',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->put('/products/'.$product->id, $this->productData($category->id, [
                'sku_code' => 'IMG-CLEAR',
            ]))
            ->assertRedirect('/products');

        $this->assertSame([], $product->fresh()->imageUrls());
        $this->assertNull($product->fresh()->image_url);
    }

    public function test_invalid_image_url_is_rejected(): void
    {
        [$admin, $category] = $this->createAdmin();

        $this->actingAs($admin)
            ->from('/products')
            ->post('/products', $this->productData($category->id, [
                'image_urls' => 'javascript:alert(1)',
            ]))
            ->assertRedirect('/products')
            ->assertSessionHasErrors('image_urls');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_more_than_five_image_urls_are_rejected(): void
    {
        [$admin, $category] = $this->createAdmin();
        $urls = implode(', ', array_map(
            static fn (int $number): string => "https://example.com/{$number}.jpg",
            range(1, 6),
        ));

        $this->actingAs($admin)
            ->from('/products')
            ->post('/products', $this->productData($category->id, ['image_urls' => $urls]))
            ->assertRedirect('/products')
            ->assertSessionHasErrors('image_urls');

        $this->assertDatabaseCount('products', 0);
    }
}
