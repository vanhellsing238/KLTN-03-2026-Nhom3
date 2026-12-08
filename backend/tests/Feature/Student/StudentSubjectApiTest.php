<?php

namespace Tests\Feature\Student;

use App\Models\Document;
use App\Models\Subject;
use App\Models\User;
use App\Services\Subjects\SubjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * MÔN-HỌC-1 – /api/student/subjects (CRUD "Môn học của tôi") và liên kết môn khi tải tài liệu cá nhân.
 */
class StudentSubjectApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/student/subjects';

    private User $student;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Document::STORAGE_DISK);
        $this->student = User::factory()->create();
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function subjectFor(User $user, string $name, ?string $description = null): Subject
    {
        $subject = new Subject;
        $subject->forceFill(['user_id' => $user->id, 'name' => $name, 'description' => $description])->save();

        return $subject;
    }

    private function documentFor(User $user, ?Subject $subject, string $subjectText = 'Cơ sở dữ liệu'): Document
    {
        $path = Document::storageDirectoryFor($user->id).'/'.uniqid().'.pdf';
        Storage::disk(Document::STORAGE_DISK)->put($path, '%PDF-1.4');
        $document = $user->documents()->make([
            'title' => 'Giáo trình',
            'subject' => $subject?->name ?? $subjectText,
            'file_path' => $path,
            'original_name' => 'giao-trinh.pdf',
            'mime_type' => Document::ALLOWED_TYPES['pdf'],
            'file_size' => 8,
        ]);
        $document->forceFill(['subject_id' => $subject?->id])->save();

        return $document;
    }

    private function pdf(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sub');
        $this->tempFiles[] = $path;
        file_put_contents($path, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");

        return new UploadedFile($path, 'bai-giang.pdf', null, null, true);
    }

    // ---------- Quyền ----------

    public function test_guest_and_admin_are_rejected(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL, ['name' => 'Toán'])->assertUnauthorized();

        $this->as(User::factory()->admin()->create());
        $this->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL, ['name' => 'Toán'])->assertForbidden();
        $this->assertSame(0, Subject::query()->count());
    }

    public function test_other_students_subject_is_not_found(): void
    {
        $other = User::factory()->create();
        $theirs = $this->subjectFor($other, 'Môn của người khác');

        $this->as($this->student);
        $this->getJson(self::URL)->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson(self::URL.'/'.$theirs->id, ['name' => 'Đổi'])->assertNotFound()
            ->assertJsonPath('message', SubjectService::NOT_FOUND);
        $this->deleteJson(self::URL.'/'.$theirs->id)->assertNotFound();
        $this->assertSame('Môn của người khác', $theirs->refresh()->name);
    }

    // ---------- Tạo / danh sách ----------

    public function test_create_and_list_sorted_with_document_counts(): void
    {
        $this->as($this->student);
        $created = $this->postJson(self::URL, ['name' => '  Cơ   sở dữ liệu ', 'description' => '  Học kỳ 1 ', 'user_id' => 999])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Cơ sở dữ liệu')
            ->assertJsonPath('data.description', 'Học kỳ 1')
            ->assertJsonPath('data.documents_count', 0)
            ->assertJsonMissingPath('data.user_id');
        $this->postJson(self::URL, ['name' => 'Giải tích', 'description' => '   '])->assertCreated()
            ->assertJsonPath('data.description', null);

        $subject = Subject::query()->findOrFail($created->json('data.id'));
        $this->assertSame($this->student->id, $subject->user_id);
        $this->documentFor($this->student, $subject);
        $this->documentFor($this->student, $subject)->delete(); // xóa mềm: không tính

        $this->getJson(self::URL)->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Cơ sở dữ liệu')
            ->assertJsonPath('data.0.documents_count', 1)
            ->assertJsonPath('data.1.name', 'Giải tích');
    }

    public function test_validation_and_duplicate_names_ignoring_case(): void
    {
        $this->as($this->student);
        $this->postJson(self::URL, ['name' => '   '])->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'Vui lòng nhập tên môn học.');
        $this->postJson(self::URL, ['name' => str_repeat('a', 101)])->assertUnprocessable()
            ->assertJsonValidationErrors('name');
        $this->postJson(self::URL, ['name' => 'Toán', 'description' => str_repeat('a', 501)])->assertUnprocessable()
            ->assertJsonValidationErrors('description');

        $this->postJson(self::URL, ['name' => 'CSDL'])->assertCreated();
        $this->postJson(self::URL, ['name' => 'csdl'])->assertUnprocessable()
            ->assertJsonPath('errors.name.0', SubjectService::DUPLICATE_NAME);

        // Người khác được dùng cùng tên
        $this->as(User::factory()->create());
        $this->postJson(self::URL, ['name' => 'CSDL'])->assertCreated();
    }

    public function test_limit_per_student(): void
    {
        for ($i = 1; $i <= Subject::MAX_PER_USER; $i++) {
            $this->subjectFor($this->student, "Môn {$i}");
        }

        $this->as($this->student)->postJson(self::URL, ['name' => 'Thêm nữa'])->assertUnprocessable()
            ->assertJsonPath('errors.name.0', SubjectService::LIMIT_REACHED);
    }

    // ---------- Sửa ----------

    public function test_rename_syncs_document_subject_text_including_trashed(): void
    {
        $subject = $this->subjectFor($this->student, 'CSDL');
        $active = $this->documentFor($this->student, $subject);
        $trashed = $this->documentFor($this->student, $subject);
        $trashed->delete();
        $unrelated = $this->documentFor($this->student, null, 'Toán');

        $this->as($this->student)->patchJson(self::URL.'/'.$subject->id, ['name' => 'Cơ sở dữ liệu'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Cơ sở dữ liệu')
            ->assertJsonPath('data.documents_count', 1);

        $this->assertSame('Cơ sở dữ liệu', $active->refresh()->subject);
        $this->assertSame('Cơ sở dữ liệu', Document::withTrashed()->findOrFail($trashed->id)->subject);
        $this->assertSame('Toán', $unrelated->refresh()->subject);
    }

    public function test_update_description_only_and_rename_conflicts(): void
    {
        $subject = $this->subjectFor($this->student, 'CSDL', 'Cũ');
        $this->subjectFor($this->student, 'Toán');

        $this->as($this->student);
        $this->patchJson(self::URL.'/'.$subject->id, ['description' => 'Mới'])->assertOk()
            ->assertJsonPath('data.name', 'CSDL')
            ->assertJsonPath('data.description', 'Mới');
        $this->patchJson(self::URL.'/'.$subject->id, ['name' => ''])->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'Vui lòng nhập tên môn học.');
        $this->patchJson(self::URL.'/'.$subject->id, ['name' => 'TOÁN'])->assertUnprocessable()
            ->assertJsonPath('errors.name.0', SubjectService::DUPLICATE_NAME);
        // Đổi hoa/thường của chính môn đó là hợp lệ
        $this->patchJson(self::URL.'/'.$subject->id, ['name' => 'csdl'])->assertOk()
            ->assertJsonPath('data.name', 'csdl');
    }

    // ---------- Xóa ----------

    public function test_delete_blocked_while_documents_exist_then_allowed(): void
    {
        $subject = $this->subjectFor($this->student, 'CSDL');
        $document = $this->documentFor($this->student, $subject);

        $this->as($this->student);
        $this->deleteJson(self::URL.'/'.$subject->id)->assertStatus(409)
            ->assertJsonPath('code', 'subject_in_use')
            ->assertJsonPath('message', SubjectService::IN_USE);

        // Tài liệu đã xóa mềm (giữ cho quiz cũ) không chặn xóa môn; chỉ mất liên kết, vẫn giữ tên môn dạng chữ
        $document->delete();
        $this->deleteJson(self::URL.'/'.$subject->id)->assertNoContent();
        $this->assertNull(Subject::query()->find($subject->id));
        $trashed = Document::withTrashed()->findOrFail($document->id);
        $this->assertNull($trashed->subject_id);
        $this->assertSame('CSDL', $trashed->subject);
    }

    // ---------- Tải tài liệu với môn ----------

    public function test_upload_with_subject_id_uses_subject_name(): void
    {
        $subject = $this->subjectFor($this->student, 'Cơ sở dữ liệu');

        $response = $this->as($this->student)->post('/api/documents', [
            'file' => $this->pdf(),
            'subject_id' => $subject->id,
            'subject' => 'bị bỏ qua',
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.subject', 'Cơ sở dữ liệu')
            ->assertJsonPath('data.subject_id', $subject->id);

        $this->assertSame($subject->id, Document::query()->findOrFail($response->json('data.id'))->subject_id);
    }

    public function test_upload_with_foreign_subject_id_is_rejected_without_storing_file(): void
    {
        $theirs = $this->subjectFor(User::factory()->create(), 'Của người khác');

        $this->as($this->student)->post('/api/documents', [
            'file' => $this->pdf(),
            'subject_id' => $theirs->id,
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonValidationErrors('subject_id');

        $this->assertSame(0, Document::query()->count());
        $this->assertSame([], Storage::disk(Document::STORAGE_DISK)->allFiles());
    }

    public function test_upload_with_subject_text_reuses_or_creates_subject(): void
    {
        $existing = $this->subjectFor($this->student, 'CSDL');

        $this->as($this->student);
        $this->post('/api/documents', ['file' => $this->pdf(), 'subject' => 'csdl'], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.subject_id', $existing->id)
            ->assertJsonPath('data.subject', 'CSDL');

        $created = $this->post('/api/documents', ['file' => $this->pdf(), 'subject' => ' Giải  tích '], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.subject', 'Giải tích');

        $subject = Subject::query()->where('user_id', $this->student->id)->where('name', 'Giải tích')->firstOrFail();
        $this->assertSame($subject->id, $created->json('data.subject_id'));
        $this->assertSame(2, Subject::query()->where('user_id', $this->student->id)->count());
    }
}
