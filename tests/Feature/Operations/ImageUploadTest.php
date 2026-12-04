<?php

namespace Tests\Feature\Operations;

use App\Support\UnggahGambar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ImageUploadTest extends TestCase
{
    public static function limits(): array
    {
        return [['photo', 1_000_000], ['banner', 5_000_000]];
    }

    #[DataProvider('limits')]
    public function test_exact_limit_requires_compression_but_one_byte_below_is_preserved(string $profile, int $limit): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(80, 60);
        ob_start();
        imagejpeg($image);
        $jpeg = ob_get_clean();
        // Legal JPEG comment segments add bytes without changing the image.
        $upload = static function (int $size) use ($jpeg): UploadedFile {
            $padding = $size - strlen($jpeg);
            $comments = '';
            while ($padding > 0) {
                $length = min($padding, 60_000);
                if ($padding - $length > 0 && $padding - $length < 4) {
                    $length -= 4;
                }
                $comments .= "\xff\xfe".pack('n', $length - 2).str_repeat('x', $length - 4);
                $padding -= $length;
            }

            return UploadedFile::fake()->createWithContent('photo.jpg', substr($jpeg, 0, 2).$comments.substr($jpeg, 2));
        };

        $original = $upload($limit - 1);
        $path = UnggahGambar::store($original, 'images', 'photo', $profile);
        $this->assertSame(hash_file('sha256', $original->getPathname()), hash('sha256', Storage::disk('public')->get($path)));
        $path = UnggahGambar::store($upload($limit), 'images', 'photo', $profile);
        $this->assertLessThan($limit, Storage::disk('public')->size($path));
        $info = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([80, 60, IMAGETYPE_WEBP], array_slice($info, 0, 3));
        $this->assertStringEndsWith('.webp', $path);
    }

    public function test_transparent_png_stays_transparent_after_lossless_compression(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(24, 24);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        $text = "Comment\0".str_repeat('x', 1_000_000);
        $chunk = pack('N', strlen($text)).'tEXt'.$text.pack('N', crc32('tEXt'.$text));
        $file = UploadedFile::fake()->createWithContent('transparent.png', substr($png, 0, 33).$chunk.substr($png, 33));
        $path = UnggahGambar::store($file, 'images', 'photo', 'evidence');
        $bytes = Storage::disk('public')->get($path);
        $this->assertLessThan(1_000_000, strlen($bytes));
        $decoded = imagecreatefromstring($bytes);
        $this->assertSame(127, imagecolorsforindex($decoded, imagecolorat($decoded, 0, 0))['alpha']);
    }

    public function test_corrupt_file_is_rejected_without_storing_it(): void
    {
        Storage::fake('public');
        try {
            UnggahGambar::store(UploadedFile::fake()->createWithContent('photo.png', 'not an image'), 'images', 'photo');
            $this->fail('Corrupt image was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('photo', $exception->errors());
            $this->assertSame([], Storage::disk('public')->allFiles());
        }
    }
}
