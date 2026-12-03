<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AvatarProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Requirement: "a PHP file renamed to .jpg must never be able to run" and
 * "a fake image is rejected or neutralised".
 *
 * Note: UploadedFile::fake() reports a MIME type based on the file NAME, which would
 * make a PHP file called shell.jpg look like a JPEG to the validator. These tests use
 * real temporary files instead, so the type is sniffed from the bytes, as in production.
 */
class AvatarUploadTest extends TestCase
{
    use RefreshDatabase;

    private const PHP_PAYLOAD = '<?php system($_GET["cmd"]); ?>';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(AvatarProcessor::DISK);
    }

    #[DataProvider('fakeImages')]
    public function test_fake_images_are_rejected_and_nothing_is_stored(string $contents, string $clientName): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => $this->realUpload($contents, $clientName)])
            ->assertSessionHasErrors('avatar');

        $this->assertNull($user->fresh()->avatar_path);
        $this->assertSame([], Storage::disk(AvatarProcessor::DISK)->allFiles());
        $this->assertFileDoesNotExist(public_path('uploads/'.$clientName));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function fakeImages(): array
    {
        return [
            'PHP file renamed to .jpg' => [self::PHP_PAYLOAD, 'shell.jpg'],
            'PHP with a GIF header' => ['GIF89a'.self::PHP_PAYLOAD, 'shell.jpg'],
            'PHP with JPEG magic bytes' => ["\xFF\xD8\xFF\xE0".self::PHP_PAYLOAD, 'shell.jpg'],
            'double extension' => [self::PHP_PAYLOAD, 'shell.php.jpg'],
            'SVG with script' => ['<svg xmlns="http://www.w3.org/2000/svg" onload="alert(document.cookie)"></svg>', 'avatar.png'],
            'HTML page' => ['<html><script>alert(document.cookie)</script></html>', 'avatar.jpg'],
        ];
    }

    public function test_a_real_jpeg_with_php_appended_is_neutralised_by_re_encoding(): void
    {
        $user = User::factory()->create();
        $polyglot = $this->jpegBytes(800, 600).self::PHP_PAYLOAD;

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => $this->realUpload($polyglot, 'innocent.jpg')])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.show'));

        $path = $user->fresh()->avatar_path;

        // Server-generated name, never the client's.
        $this->assertMatchesRegularExpression('#^avatars/[0-9a-f-]{36}\.jpg$#', $path);

        // The stored file is a freshly encoded 512x512 JPEG with no trace of the payload.
        $stored = Storage::disk(AvatarProcessor::DISK)->get($path);
        $this->assertStringNotContainsString('<?php', $stored);
        $this->assertStringNotContainsString('system(', $stored);

        $info = getimagesizefromstring($stored);
        $this->assertSame([512, 512, IMAGETYPE_JPEG], [$info[0], $info[1], $info[2]]);

        // And it lives outside the web root.
        $this->assertStringStartsNotWith(public_path(), Storage::disk(AvatarProcessor::DISK)->path($path));
        $this->assertFileDoesNotExist(public_path('uploads/innocent.jpg'));
    }

    public function test_the_processor_rejects_non_images_even_if_validation_were_bypassed(): void
    {
        // A fake file whose name says JPEG but whose bytes are PHP.
        $file = UploadedFile::fake()->createWithContent('shell.jpg', self::PHP_PAYLOAD);

        try {
            app(AvatarProcessor::class)->store($file);
            $this->fail('A PHP file must not be accepted as an image.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('avatar', $e->errors());
        }

        $this->assertSame([], Storage::disk(AvatarProcessor::DISK)->allFiles());
    }

    public function test_avatars_are_served_as_images_with_nosniff(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->image('me.png', 300, 300)])
            ->assertSessionHasNoErrors();

        $user->refresh();

        $this->actingAs($user)
            ->get(route('avatar.show', $user))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_uploading_a_new_avatar_deletes_the_old_file(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->image('one.jpg', 200, 200)]);
        $firstPath = $user->fresh()->avatar_path;

        $this->actingAs($user->fresh())->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->image('two.jpg', 200, 200)]);
        $secondPath = $user->fresh()->avatar_path;

        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk(AvatarProcessor::DISK)->assertMissing($firstPath);
        Storage::disk(AvatarProcessor::DISK)->assertExists($secondPath);
    }

    /**
     * A genuine uploaded file backed by a temp file, so MIME detection reads the bytes.
     */
    private function realUpload(string $contents, string $clientName): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $contents);

        // Lie about the type the way an attacker would; the server must not care.
        return new UploadedFile($path, $clientName, 'image/jpeg', null, true);
    }

    private function jpegBytes(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 30, 120, 200));

        ob_start();
        imagejpeg($image, null, 90);

        return (string) ob_get_clean();
    }
}
