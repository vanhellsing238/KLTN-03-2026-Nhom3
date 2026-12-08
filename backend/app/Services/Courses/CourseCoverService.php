<?php

namespace App\Services\Courses;

use App\Models\Course;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Ảnh bìa khóa học (COURSE-COVER). Ảnh là nội dung trình bày, không ảnh hưởng điều kiện công bố/hoàn thành nên được đổi
 * cả khi khóa học đã công bố hoặc đã có sinh viên đăng ký.
 *
 * - Tệp lưu trên disk private `course-covers/{course_id}/{uuid}.{ext}` (tên do server sinh), phục vụ qua route riêng.
 * - Đổi/xóa ảnh trong transaction đang khóa dòng `courses`; tệp cũ chỉ bị xóa SAU khi commit. Lưu database thất bại →
 *   xóa tệp mới để không để lại tệp mồ côi.
 */
class CourseCoverService
{
    public function __construct(private readonly CourseStructureGuard $guard) {}

    public function replace(Course $course, UploadedFile $image): Course
    {
        $extension = strtolower((string) $image->guessExtension());
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        $path = $image->storeAs(Course::coverDirectoryFor($course->id), Str::uuid().'.'.$extension, Course::COVER_DISK);
        if ($path === false) {
            abort(500, 'Không thể lưu ảnh bìa. Vui lòng thử lại.');
        }

        try {
            [$updated, $oldPath] = DB::transaction(function () use ($course, $path): array {
                $locked = $this->guard->lockCourse($course);
                $oldPath = $locked->cover_image_path;
                $locked->forceFill(['cover_image_path' => $path])->save();

                return [$locked, $oldPath];
            });
        } catch (Throwable $exception) {
            Storage::disk(Course::COVER_DISK)->delete($path);
            throw $exception;
        }

        $this->deleteFile($oldPath);

        return $updated;
    }

    public function remove(Course $course): Course
    {
        [$updated, $oldPath] = DB::transaction(function () use ($course): array {
            $locked = $this->guard->lockCourse($course);
            $oldPath = $locked->cover_image_path;
            $locked->forceFill(['cover_image_path' => null])->save();

            return [$locked, $oldPath];
        });

        $this->deleteFile($oldPath);

        return $updated;
    }

    private function deleteFile(?string $path): void
    {
        // Chỉ xóa tệp nằm trong thư mục ảnh bìa (không bao giờ theo một đường dẫn tùy ý)
        if (is_string($path) && str_starts_with($path, 'course-covers/') && ! str_contains($path, '..')) {
            Storage::disk(Course::COVER_DISK)->delete($path);
        }
    }
}
