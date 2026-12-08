<?php

namespace App\Http\Controllers\Api\Student;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\Subjects\StoreSubjectRequest;
use App\Http\Requests\Student\Subjects\UpdateSubjectRequest;
use App\Http\Resources\Student\Subjects\SubjectResource;
use App\Models\Subject;
use App\Services\Subjects\SubjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * "Môn học của tôi" (MÔN-HỌC-1; route: auth:sanctum + role:student – admin nhận 403, không có API admin).
 * Môn của người khác → 404 như không tồn tại. Quy tắc trùng tên, giới hạn, đổi tên, xóa: SubjectService.
 */
class StudentSubjectController extends Controller
{
    public function __construct(private readonly SubjectService $subjects) {}

    /**
     * GET /api/student/subjects – mọi môn của sinh viên (sắp theo tên) kèm số tài liệu.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return SubjectResource::collection(
            $this->subjects->queryFor($request->user())->limit(Subject::MAX_PER_USER)->get()
        );
    }

    /**
     * POST /api/student/subjects – { name, description? } → 201
     */
    public function store(StoreSubjectRequest $request): JsonResponse
    {
        $user = $request->user();
        $subject = $this->subjects->create($user, (string) $request->validated('name'), $request->validated('description'));

        return (new SubjectResource($this->subjects->findOwned($user, (string) $subject->id)))
            ->response()->setStatusCode(201);
    }

    /**
     * PATCH /api/student/subjects/{subject} – { name?, description? }
     */
    public function update(UpdateSubjectRequest $request, string $subject): SubjectResource
    {
        $user = $request->user();
        $this->subjects->update($this->subjects->findOwned($user, $subject), $request->validated());

        return new SubjectResource($this->subjects->findOwned($user, $subject));
    }

    /**
     * DELETE /api/student/subjects/{subject} → 204; còn tài liệu → 409 subject_in_use
     */
    public function destroy(Request $request, string $subject): JsonResponse
    {
        $this->subjects->delete($this->subjects->findOwned($request->user(), $subject));

        return response()->json(null, 204);
    }
}
