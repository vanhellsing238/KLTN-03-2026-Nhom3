<?php

namespace App\Services\Subjects;

use App\Models\Document;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quy tắc môn học cá nhân (MÔN-HỌC-1):
 *  - tên môn duy nhất trong phạm vi một sinh viên, không phân biệt hoa/thường (MySQL còn bỏ qua dấu theo collation);
 *  - tối đa Subject::MAX_PER_USER môn mỗi sinh viên;
 *  - đổi tên môn cập nhật cột chữ documents.subject của mọi tài liệu thuộc môn (kể cả đã xóa mềm) trong cùng
 *    transaction, để lọc/AI/thống kê vẫn đọc đúng tên;
 *  - chỉ xóa được môn không còn tài liệu chưa xóa (409 subject_in_use); tài liệu đã xóa mềm mất liên kết (FK SET NULL).
 */
class SubjectService
{
    public const DUPLICATE_NAME = 'Bạn đã có môn học với tên này.';

    public const LIMIT_REACHED = 'Bạn đã có tối đa '.Subject::MAX_PER_USER.' môn học. Hãy xóa bớt môn không dùng trước khi tạo mới.';

    public const IN_USE = 'Môn học còn tài liệu. Hãy xóa hoặc chuyển các tài liệu sang môn khác trước khi xóa môn.';

    public const NOT_FOUND = 'Không tìm thấy môn học.';

    /**
     * Tạo môn mới. $field là tên trường báo lỗi (API môn học dùng "name", tải tài liệu dùng "subject").
     */
    public function create(User $user, string $name, ?string $description, string $field = 'name'): Subject
    {
        $name = self::normalizeName($name);

        return $this->guardUnique($field, fn () => DB::transaction(function () use ($user, $name, $description, $field): Subject {
            $this->lockUser($user);
            if ($this->findByName($user, $name) !== null) {
                throw ValidationException::withMessages([$field => self::DUPLICATE_NAME]);
            }
            if (Subject::query()->where('user_id', $user->id)->count() >= Subject::MAX_PER_USER) {
                throw ValidationException::withMessages([$field => self::LIMIT_REACHED]);
            }

            $subject = new Subject;
            $subject->forceFill([
                'user_id' => $user->id,
                'name' => $name,
                'description' => self::normalizeDescription($description),
            ])->save();

            return $subject;
        }));
    }

    /**
     * Cập nhật tên/mô tả (chỉ các khóa có trong $data). Đổi tên → đồng bộ documents.subject của tài liệu thuộc môn.
     *
     * @param  array{name?: string, description?: string|null}  $data
     */
    public function update(Subject $subject, array $data): Subject
    {
        return $this->guardUnique('name', fn () => DB::transaction(function () use ($subject, $data): Subject {
            $locked = Subject::query()->lockForUpdate()->findOrFail($subject->id);

            if (array_key_exists('name', $data)) {
                $name = self::normalizeName($data['name']);
                $other = $this->findByName($locked->user, $name);
                if ($other !== null && $other->id !== $locked->id) {
                    throw ValidationException::withMessages(['name' => self::DUPLICATE_NAME]);
                }
                if ($name !== $locked->name) {
                    $locked->name = $name;
                    Document::withTrashed()->where('subject_id', $locked->id)->update(['subject' => $name]);
                }
            }
            if (array_key_exists('description', $data)) {
                $locked->description = self::normalizeDescription($data['description']);
            }
            $locked->save();

            return $locked;
        }));
    }

    /**
     * Xóa hẳn môn khi không còn tài liệu chưa xóa thuộc môn; ngược lại 409 subject_in_use.
     */
    public function delete(Subject $subject): void
    {
        DB::transaction(function () use ($subject): void {
            $locked = Subject::query()->lockForUpdate()->findOrFail($subject->id);
            $inUse = Document::query()->where('subject_id', $locked->id)->lockForUpdate()->exists();
            if ($inUse) {
                throw new HttpResponseException(response()->json([
                    'message' => self::IN_USE,
                    'code' => 'subject_in_use',
                ], 409));
            }
            $locked->delete();
        });
    }

    /**
     * Môn cho tài liệu đang tải lên: theo subject_id (phải thuộc người gọi) hoặc theo tên (tìm môn trùng tên, chưa có
     * thì tạo mới – tương thích client cũ gửi chữ).
     */
    public function resolveForDocument(User $user, ?int $subjectId, ?string $name): Subject
    {
        if ($subjectId !== null) {
            $subject = Subject::query()->where('user_id', $user->id)->find($subjectId);
            if ($subject === null) {
                throw ValidationException::withMessages(['subject_id' => 'Môn học không tồn tại hoặc không thuộc về bạn.']);
            }

            return $subject;
        }

        $normalized = self::normalizeName((string) $name);

        return $this->findByName($user, $normalized)
            ?? $this->retryOnDuplicate(fn () => $this->create($user, $normalized, null, 'subject'),
                fn () => $this->findByName($user, $normalized));
    }

    /**
     * Danh sách môn của sinh viên kèm số tài liệu (chưa xóa), sắp theo tên.
     *
     * @return Builder<Subject>
     */
    public function queryFor(User $user): Builder
    {
        return Subject::query()
            ->where('user_id', $user->id)
            ->withCount('documents')
            ->orderBy('name')
            ->orderBy('id');
    }

    public function findOwned(User $user, string $id): Subject
    {
        $subject = ctype_digit($id)
            ? $this->queryFor($user)->find((int) $id)
            : null;

        abort_if($subject === null, 404, self::NOT_FOUND);

        return $subject;
    }

    public static function normalizeName(string $name): string
    {
        // Gộp khoảng trắng liên tiếp để "Cơ  sở dữ liệu" và "Cơ sở dữ liệu" là một môn
        return (string) preg_replace('/\s+/u', ' ', trim($name));
    }

    private static function normalizeDescription(?string $description): ?string
    {
        $text = trim((string) $description);

        return $text === '' ? null : $text;
    }

    /**
     * Tìm môn trùng tên: theo collation của database, kèm so khớp chữ thường để SQLite (phân biệt hoa/thường) cũng
     * coi "CSDL" và "csdl" là một môn.
     */
    private function findByName(User $user, string $name): ?Subject
    {
        return Subject::query()
            ->where('user_id', $user->id)
            ->where(fn (Builder $query) => $query->where('name', $name)
                ->orWhereRaw('LOWER(name) = ?', [mb_strtolower($name)]))
            ->orderBy('id')
            ->first();
    }

    /**
     * Khóa dòng users của người gọi để hai request song song không vượt giới hạn số môn / tạo trùng.
     */
    private function lockUser(User $user): void
    {
        DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
    }

    /**
     * UNIQUE (user_id, name) là lớp bảo vệ cuối (vd MySQL coi "Toán" và "Toan" là trùng): đổi lỗi database thành 422.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function guardUnique(string $field, callable $callback): mixed
    {
        try {
            return $callback();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([$field => self::DUPLICATE_NAME]);
        }
    }

    /**
     * Tạo môn khi tải tài liệu: nếu request song song vừa tạo cùng tên thì dùng môn đó.
     *
     * @param  callable(): Subject  $create
     * @param  callable(): ?Subject  $find
     */
    private function retryOnDuplicate(callable $create, callable $find): Subject
    {
        try {
            return $create();
        } catch (ValidationException $exception) {
            $existing = $find();
            if ($existing !== null) {
                return $existing;
            }
            throw $exception;
        }
    }
}
