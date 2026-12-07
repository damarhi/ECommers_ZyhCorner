<?php

namespace Tests\Feature\Operations;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicStorageServingTest extends TestCase
{
    public function test_public_storage_route_serves_allowed_images_with_safe_headers(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/cake-sample.jpg', 'fake-jpeg-bytes');
        Storage::disk('public')->put('banners/hero.webp', 'fake-webp-bytes');

        $response = $this->get('/storage/products/cake-sample.jpg');
        $response->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get('/storage/banners/hero.webp')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');
    }

    public function test_public_storage_route_blocks_traversal_and_non_image_files(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/shell.php', '<?php echo 1;');
        Storage::disk('public')->put('banners/xss.svg', '<svg><script>alert(1)</script></svg>');
        Storage::disk('public')->put('uploads/page.html', '<h1>hi</h1>');

        $this->get('/storage/products/shell.php')->assertNotFound();
        $this->get('/storage/banners/xss.svg')->assertNotFound();
        $this->get('/storage/uploads/page.html')->assertNotFound();
        $this->get('/storage/../.env')->assertNotFound();
        $this->get('/storage/products/../../config/app.php')->assertNotFound();
        $this->get('/storage/products/missing.png')->assertNotFound();
    }
}
