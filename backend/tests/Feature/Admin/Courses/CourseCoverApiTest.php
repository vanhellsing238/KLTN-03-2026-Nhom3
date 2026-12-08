<?php

namespace Tests\Feature\Admin\Courses;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * COURSE-COVER – admin tải/xóa ảnh bìa khóa học, route công khai phục vụ ảnh, cover_url trong resource.
 */
class CourseCoverApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Course::COVER_DISK);
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/admin']);
        $this->admin = User::factory()->admin()->create();
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    /**
     * Ảnh hợp lệ tối giản theo định dạng (không cần extension GD): đủ để finfo nhận MIME và getimagesize đọc kích thước.
     */
    private function image(string $name, int $width, int $height): UploadedFile
    {
        $bytes = match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            'png' => (function () use ($width, $height): string {
                $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
                $rows = str_repeat("\0".str_repeat("\0\0\0", $width), $height);

                return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
                    .$chunk('IDAT', gzcompress($rows)).$chunk('IEND', '');
            })(),
            'jpg', 'jpeg' => "\xFF\xD8\xFF\xE0".pack('n', 16)."JFIF\0\x01\x01\0".pack('nn', 1, 1)."\0\0"
                ."\xFF\xC0".pack('n', 17)."\x08".pack('nn', $height, $width)."\x03\x01\x22\x00\x02\x11\x01\x03\x11\x01\xFF\xD9",
            'webp' => (function () use ($width, $height): string {
                $vp8x = 'VP8X'.pack('V', 10)."\0\0\0\0".substr(pack('V', $width - 1), 0, 3).substr(pack('V', $height - 1), 0, 3);

                return 'RIFF'.pack('V', 4 + strlen($vp8x)).'WEBP'.$vp8x;
            })(),
            'gif' => 'GIF89a'.pack('vv', $width, $height)."\0\0\0;",
        };

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    private function upload(Course $course, UploadedFile $image): TestResponse
    {
        return $this->as($this->admin)->post("/api/admin/courses/{$course->id}/cover", ['image' => $image], ['Accept' => 'application/json']);
    }

    public function test_admin_uploads_cover_and_anyone_can_fetch_it(): void
    {
        $course = Course::factory()->published()->create();

        $response = $this->upload($course, $this->image('bia.png', 800, 450))
            ->assertOk()
            ->assertJsonMissingPath('data.cover_image_path');
        $url = $response->json('data.cover_url');
        $this->assertIsString($url);
        $this->assertStringContainsString("/api/course-covers/{$course->id}?v=", $url);

        $path = $course->refresh()->cover_image_path;
        $this->assertMatchesRegularExpression("#^course-covers/{$course->id}/[0-9a-f-]{36}\\.png$#", $path);
        Storage::disk(Course::COVER_DISK)->assertExists($path);

        // Không cần đăng nhập để tải ảnh
        $this->app['auth']->forgetGuards();
        $image = $this->get(parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY));
        $image->assertOk();
        $this->assertSame('image/png', $image->headers->get('Content-Type'));
        $this->assertSame('nosniff', $image->headers->get('X-Content-Type-Options'));

        // Sinh viên thấy cover_url trong danh mục khóa học
        $this->as(User::factory()->create())->getJson('/api/student/courses')->assertOk()
            ->assertJsonPath('data.0.cover_url', $url)
            ->assertJsonMissingPath('data.0.cover_image_path');
    }

    public function test_replacing_cover_deletes_old_file_and_changes_version(): void
    {
        $course = Course::factory()->create();
        $first = $this->upload($course, $this->image('a.jpg', 400, 300))->assertOk()->json('data.cover_url');
        $oldPath = $course->refresh()->cover_image_path;

        $second = $this->upload($course, $this->image('b.webp', 400, 300))->assertOk()->json('data.cover_url');
        $newPath = $course->refresh()->cover_image_path;

        $this->assertNotSame($first, $second);
        $this->assertStringEndsWith('.webp', $newPath);
        Storage::disk(Course::COVER_DISK)->assertMissing($oldPath);
        Storage::disk(Course::COVER_DISK)->assertExists($newPath);
    }

    public function test_cover_can_change_after_enrollment_and_be_removed(): void
    {
        $course = Course::factory()->published()->create();
        Enrollment::factory()->create(['course_id' => $course->id]);
        $this->upload($course, $this->image('a.png', 400, 300))->assertOk();
        $path = $course->refresh()->cover_image_path;

        $this->as($this->admin)->deleteJson("/api/admin/courses/{$course->id}/cover")->assertOk()
            ->assertJsonPath('data.cover_url', null);
        $this->assertNull($course->refresh()->cover_image_path);
        Storage::disk(Course::COVER_DISK)->assertMissing($path);
        $this->get("/api/course-covers/{$course->id}")->assertNotFound();
    }

    public function test_invalid_images_are_rejected(): void
    {
        $course = Course::factory()->create();
        $cases = [
            'thiếu ảnh' => null,
            'pdf' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
            'svg' => UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            'gif' => $this->image('a.gif', 400, 300),
            'quá nhỏ' => $this->image('a.png', 150, 80),
            'quá nặng' => $this->image('a.png', 400, 300)->size(3000),
        ];
        foreach ($cases as $name => $file) {
            $this->as($this->admin)->post("/api/admin/courses/{$course->id}/cover", $file ? ['image' => $file] : [], ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors('image');
            $this->assertNull($course->refresh()->cover_image_path, $name);
        }
        $this->assertSame([], Storage::disk(Course::COVER_DISK)->allFiles());
    }

    public function test_only_admin_can_change_cover(): void
    {
        $course = Course::factory()->create();
        $image = $this->image('a.png', 400, 300);

        $this->post("/api/admin/courses/{$course->id}/cover", ['image' => $image], ['Accept' => 'application/json'])->assertUnauthorized();
        $this->as(User::factory()->create())->post("/api/admin/courses/{$course->id}/cover", ['image' => $image], ['Accept' => 'application/json'])->assertForbidden();
        $this->as(User::factory()->create())->deleteJson("/api/admin/courses/{$course->id}/cover")->assertForbidden();
        $this->assertNull($course->refresh()->cover_image_path);
    }

    public function test_cover_route_404_for_missing_deleted_or_coverless_course(): void
    {
        $course = Course::factory()->create();
        $this->get("/api/course-covers/{$course->id}")->assertNotFound();
        $this->get('/api/course-covers/999999')->assertNotFound();

        $this->upload($course, $this->image('a.png', 400, 300))->assertOk();
        $course->delete();
        $this->app['auth']->forgetGuards();
        $this->get("/api/course-covers/{$course->id}")->assertNotFound();
    }

    public function test_cover_route_ignores_paths_outside_course_folder(): void
    {
        $course = Course::factory()->create();
        Storage::disk(Course::COVER_DISK)->put('documents/1/secret.png', 'x');
        $course->forceFill(['cover_image_path' => 'documents/1/secret.png'])->save();

        $this->get("/api/course-covers/{$course->id}")->assertNotFound();
    }
}
