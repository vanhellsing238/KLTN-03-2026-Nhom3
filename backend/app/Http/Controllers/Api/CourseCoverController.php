<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ResolvesCourse;
use App\Http\Controllers\Controller;
use App\Models\Course;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /api/course-covers/{course} – phục vụ ảnh bìa khóa học (COURSE-COVER).
 *
 * Không yêu cầu đăng nhập: ảnh bìa là nội dung trình bày công khai của khóa học (thẻ <img> không gửi header xác thực).
 * Khóa học đã xóa mềm hoặc chưa có ảnh → 404. Chỉ đọc tệp trong thư mục ảnh bìa của chính khóa học; trả kèm
 * Content-Type theo nội dung, nosniff và cache (URL có tham số phiên bản đổi theo tệp).
 */
class CourseCoverController extends Controller
{
    use ResolvesCourse;

    private const TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public function __invoke(string $course): Response
    {
        $found = $this->findCourse($course);
        $path = $found->cover_image_path;
        $disk = Storage::disk(Course::COVER_DISK);
        $extension = is_string($path) ? strtolower(pathinfo($path, PATHINFO_EXTENSION)) : '';

        $valid = is_string($path)
            && str_starts_with($path, Course::coverDirectoryFor($found->id).'/')
            && ! str_contains($path, '..')
            && isset(self::TYPES[$extension])
            && $disk->exists($path);
        abort_unless($valid, 404, 'Khóa học chưa có ảnh bìa.');

        return $disk->response($path, null, [
            'Content-Type' => self::TYPES[$extension],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
