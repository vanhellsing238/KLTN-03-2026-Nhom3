# PROJECT_STATUS – EduAI LMS

> Tài liệu ghi nhớ trạng thái dự án cho phiên làm việc tiếp theo.
> Cập nhật: **02/12/2026** (sau P0.3-3 – hoàn thành khóa học và chứng chỉ; commit `7950068`, `55a10a5`). Bản trước:
> 23/11/2026 (sau P0.2b). Không chứa mật khẩu, API key, `APP_KEY` hay nội dung `.env`.
>
> Quy ước trạng thái chức năng: **DONE** = có implementation và bằng chứng kiểm thử; **PARTIAL** = có một phần, còn
> thiếu phần ghi rõ; **NOT IMPLEMENTED** = chưa có implementation (trang giữ chỗ không được tính là chức năng).

---

## 1. Tên và mục tiêu dự án

**Đề tài:** Xây dựng hệ thống hỗ trợ học tập cá nhân hóa ứng dụng trí tuệ nhân tạo (đồ án tốt nghiệp).

Web hỗ trợ **sinh viên học tập cá nhân hóa**: đăng ký/đăng nhập, tải và quản lý tài liệu, AI tóm tắt tài liệu,
tạo quiz trắc nghiệm từ tài liệu và tự chấm điểm, gợi ý lộ trình/bài tập dựa trên kết quả, kế hoạch học
theo môn và thời gian, mục tiêu học tập, chatbot hỏi đáp, thống kê tiến độ; **khóa học** do quản trị viên quản lý
và **chứng chỉ** hoàn thành khóa học. (Đây là phạm vi đề tài – trạng thái triển khai thực tế ở mục 4.)

**Hai vai trò** (cột `users.role`, phạm vi mở rộng đã duyệt 17/11/2026):
- **Sinh viên (`student`)**: đăng ký công khai luôn là sinh viên; học tập cá nhân, đăng ký khóa học, làm quiz,
  nhận chứng chỉ.
- **Quản trị viên (`admin`)**: quản lý khóa học, học liệu/quiz của khóa học, điều kiện hoàn thành; thu hồi/khôi phục
  chứng chỉ (chưa triển khai – mục 4). **Không** mặc định xem dữ liệu cá nhân riêng tư của sinh viên.

Không có giảng viên, đa tenant, thanh toán, đặt lịch cố vấn hay trang xác minh chứng chỉ công khai.

Tài liệu phạm vi: `PROJECT_SCOPE.md`; quy tắc làm việc: `.claude/CLAUDE.md`; thiết kế dữ liệu:
`ERD_EduAI_LMS.puml/plantuml_export.puml` (ERD v2.2) + `ERD_EduAI_LMS.puml/ERD_DATABASE_STATUS.md`.

## 2. Công nghệ

| Phần | Công nghệ |
|---|---|
| Frontend | Vue 3.5, Vite 8, Vue Router 5, Pinia 4, Axios 1.21, Tailwind CSS 4.3 (`@tailwindcss/vite`), ESLint 10 + Prettier 3 |
| Backend | Laravel 13.40 (`composer.lock` v13.40.0), **PHP ≥ 8.4.1** (`composer.json` `^8.4.1`; máy dev chạy PHP 8.5 Herd-lite), Laravel Sanctum 4 (SPA cookie, `composer.lock` v4.3.3), PHPUnit 12, Pint, smalot/pdfparser 2.13 |
| Database | MySQL 8.4.3 (Laragon); database ứng dụng `eduai_lms`, database kiểm thử/demo `eduai_lms_test`; PHPUnit dùng SQLite in-memory |
| AI | API AI theo giao thức OpenAI Chat Completions (biến `OPENAI_*`) – **chỉ gọi từ backend Laravel**. Đã triển khai: tạo quiz khóa học bằng AI (admin tạo → xem trước → duyệt/từ chối → gắn khóa học bằng API riêng). Provider đã kiểm chứng: Google Gemini qua endpoint tương thích OpenAI, model `gemini-3.5-flash-lite` |
| Thiết kế | Google Stitch (`design-stitch/`), design system "Cognitive Horizon" |

## 3. Cấu trúc thư mục (02/12/2026)

```
DoAnTotNghiep/              (thư mục gốc repository)
├─ .claude/                 CLAUDE.md + skills (bị .gitignore – chỉ có ở máy local)
├─ PROJECT_SCOPE.md         (bị .gitignore – chỉ có ở máy local), PROJECT_STATUS.md (tệp này, được theo dõi bằng Git)
├─ ERD_EduAI_LMS.puml/      plantuml_export.puml (ERD v2.2), ERD_DATABASE_STATUS.md
├─ .github/workflows/       backend-tests.yml (CI backend)
├─ design-stitch/           màn hình Stitch (code.html + screen.png) + DESIGN.md
├─ tests/student-courses/   mock API (mock-student-api.mjs) + E2E sinh viên S1–S7 (CDP, Chrome headless)
├─ backend/                 Laravel
│  ├─ app/Http/Controllers/Api/  AuthController, PasswordResetController, DocumentController,
│  │                             DocumentExtractionController,
│  │                             Admin/{AdminAccess,AdminCourse,AdminCourseMaterial,AdminCourseQuiz,AdminCourseAiQuiz}Controller,
│  │                             Student/{StudentCourse,StudentCourseMaterial,StudentMaterialCompletion,StudentQuiz,
│  │                             StudentQuizSubmission,StudentCertificate}Controller
│  ├─ app/Models/                User, Document, Quiz, Question, Course, CourseDocument, CourseQuiz,
│  │                             CourseCompletionRequirement, CourseStatusHistory, Enrollment, EnrollmentDocumentProgress,
│  │                             Submission, SubmissionAnswer, Certificate, CertificateStatusHistory
│  │                             (+ 5 model còn rỗng: StudyPlan, LearningGoal, AiRecommendation, AiConversation, AiMessage)
│  ├─ app/Policies/              CoursePolicy, CourseDocumentPolicy, CertificatePolicy
│  ├─ app/Services/Ai/           OpenAiQuizGenerator, GeneratedQuizValidator, CourseQuizGenerationService
│  ├─ app/Services/Courses/      CourseStructureGuard, CourseLifecycleService, CoursePublicationChecker, CourseMaterialService,
│  │                             CourseQuizService, StudentEnrollmentService, EnrollmentProgressCalculator,
│  │                             MaterialCompletionService, CourseCompletionEvaluator (+ CompletionEvaluation)
│  ├─ app/Services/Quizzes/      QuizAttemptResolver, QuizAttempt, QuizGrader, QuizSubmissionService
│  ├─ app/Services/Certificates/ CertificateIssuer, CertificateCodeGenerator, CertificateIssueResult
│  ├─ app/Services/Documents/    trích xuất văn bản PDF/DOCX/PPTX/TXT (giới hạn an toàn PDF)
│  ├─ app/Console/Commands/      CreateAdminCommand (`app:create-admin`), ReconcileCertificatesCommand (`certificates:reconcile`)
│  ├─ database/migrations/       30 migration (mục 6)
│  ├─ routes/api.php
│  └─ tests/                     TestCase (chặn chạy ngoài SQLite in-memory), Feature/{Auth,Documents,Courses,Admin,Student,
│                                Quizzes,Certificates,Database}, Unit
└─ frontend/src/
   ├─ pages/                     LandingPage, auth/, dashboard/, documents/, courses/ (CourseCatalog, CourseDetail,
   │                             MaterialReader, QuizTake, MyCourses), certificates/ (MyCertificates, CertificateView),
   │                             admin/ (AdminHome, courses/AdminCourses, AdminCourseForm, AdminCourseDetail),
   │                             subjects/, quizzes/, roadmap/, analytics/, chat/ (5 trang giữ chỗ), dev/UiKitPage, NotFound, Forbidden
   ├─ components/features/       admin-courses/, auth/, certificates/, dashboard/, documents/, landing/, student-courses/,
   │                             student-quizzes/
   ├─ services/                  http.js, csrf.js, apiError.js, courseApiError.js, authService.js, documentService.js,
   │                             extractedContent.js, admin{,Course,CourseMaterial,CourseQuiz,AiQuiz}Service.js,
   │                             studentCourse{,Material}Service.js, studentQuizService.js, courseProgress.js,
   │                             studentCertificateService.js
   ├─ router/                    routes.js, guards.js (requiresAuth, guestOnly, role)
   ├─ stores/                    auth.js, documents.js
   └─ mocks/                     landingPreview.js (dữ liệu mẫu có nhãn, chỉ trang chủ)
```

## 4. Trạng thái chức năng (02/12/2026)

| Nhóm | Chức năng | Trạng thái | Bằng chứng / ghi chú |
|---|---|---|---|
| Xác thực | Đăng ký (luôn `student`), đăng nhập, đăng xuất, ghi nhớ đăng nhập | DONE | PHPUnit; E2E S5.1 với backend thật; dùng thật khi kiểm thử 30/11–02/12 |
| | Quên / đặt lại mật khẩu | DONE (chưa thử email thật) | PHPUnit |
| | Phân quyền `student`/`admin` (middleware `role`, policy) | DONE | PHPUnit; kiểm tra thật 401/403/404 (P0.3-3D-C2) |
| Admin | Quản lý khóa học: tạo/sửa/xóa mềm, công bố/gỡ công bố (lý do bắt buộc), lịch sử trạng thái, điều kiện hoàn thành, khóa cấu trúc sau enrollment đầu tiên | DONE | PHPUnit; RC1–RC9 trên MySQL test; giao diện admin |
| | Học liệu khóa học (tài liệu): tải lên, gắn, ngừng sử dụng, gỡ, trích xuất, xem nội dung | DONE | PHPUnit; giao diện admin. Chưa hỗ trợ video |
| | Quiz khóa học: gắn quiz đã duyệt, đổi bắt buộc/thứ tự, gỡ | DONE | PHPUnit; giao diện admin |
| | **AI tạo quiz** từ học liệu đã trích xuất → xem trước → duyệt/từ chối (lý do) | DONE | PHPUnit (13 test API); gọi Gemini thật thành công (quiz 79 trên `eduai_lms_test`) |
| | Admin chỉ thấy **số lượng** lượt đăng ký | DONE | `enrollments_count`; không có API admin trả tiến độ/điểm |
| | Dashboard quản trị | PARTIAL | `AdminHomePage` chỉ xác nhận quyền và dẫn tới quản lý khóa học; chưa có số liệu |
| | Thu hồi / khôi phục chứng chỉ | NOT IMPLEMENTED | Có schema + lịch sử + CHECK lý do; chưa có API/UI admin |
| Sinh viên | Dashboard (khóa học, tài liệu gần đây) | DONE | E2E S4-dashboard (mock); chưa thử với backend thật |
| | Danh mục, chi tiết, đăng ký (idempotent), khóa học của tôi | DONE | PHPUnit; E2E S1, S2 (mock); GET thật P0.3-3D-C2 |
| | Đọc học liệu (văn bản đã trích xuất) | DONE | PHPUnit; E2E S3 (mock); dùng thật. Không xem file gốc PDF inline |
| | Xác nhận hoàn thành học liệu (P2-3) | DONE | PHPUnit; E2E S6 (mock); dùng thật (document 92) |
| | Tiến độ học liệu C1 | DONE | `EnrollmentProgressCalculator`; PHPUnit; hiển thị ở thẻ/chi tiết khóa học |
| | Làm quiz khóa học, chấm ở server, lưu từng câu trả lời (snapshot), xem kết quả ngay sau khi nộp | DONE | PHPUnit; E2E S5 (mock); nộp thật (submission 8–10) |
| | Lịch sử bài làm và xem lại bài cũ | NOT IMPLEMENTED | Chưa có `GET …/submissions`, `GET …/submissions/{id}` |
| | Xét hoàn thành khóa học + cấp chứng chỉ tự động | DONE | `CourseCompletionEvaluator`, `CertificateIssuer`; PHPUnit; MySQL test (migration, 6 CHECK 19/19); demo thật P0.3-3D-C3 (chứng chỉ #2) |
| | Danh sách, chi tiết, in chứng chỉ (trang HTML, `window.print()`) | DONE | PHPUnit; E2E S7 (mock); xem thật bằng UI (C3). Chưa in giấy thật |
| | Tài liệu cá nhân (tải lên, danh sách, xóa) + trích xuất nội dung | DONE | PHPUnit; E2E S4-documents (mock) |
| AI / cá nhân hóa | AI tóm tắt tài liệu | NOT IMPLEMENTED | Trang chi tiết tài liệu ghi "sẽ được bổ sung" |
| | Quiz cá nhân do sinh viên tạo | NOT IMPLEMENTED | `/quizzes` là trang giữ chỗ |
| | Video (tải lên/YouTube) + theo dõi thời gian xem | NOT IMPLEMENTED | Chỉ có enum `material_type = video`, `video_watch_threshold_percent`, cột video của `enrollment_document_progress` |
| | Chatbot AI, lộ trình/bài tập bổ sung, kế hoạch học, mục tiêu + cảnh báo, thống kê cá nhân | NOT IMPLEMENTED | Trang giữ chỗ `/chat`, `/roadmap`, `/analytics`, `/subjects` |

## 5. Sprint và lịch sử Git

Lịch sử Git được tạo lại/gộp với remote nhóm `origin` (`github.com/HoangThuy1625/Nhom03`) ngày 30/11/2026; **các
hash ghi trong bản tài liệu trước (ac71a08, 6af6792, …) không còn tồn tại**. Luôn xác minh bằng `git log`.

```
55a10a5 feat(frontend): tiến độ học liệu, xác nhận hoàn thành và trang chứng chỉ của sinh viên (P2-3, P0.3-3C)
7950068 feat(backend): xác nhận hoàn thành học liệu, xét điều kiện hoàn thành và cấp chứng chỉ khóa học (P2-3, P0.3-3)
21d1238 Merge branch 'main' of https://github.com/HoangThuy1625/Nhom03
b62294c Cập nhật .gitignore
b349f30 Thêm sinh quiz bằng AI cho khóa học và tính tiến độ đăng ký
eac753b Gộp README
5f28a62 Khởi tạo dự án hệ thống hỗ trợ học tập AI        (mốc 30/11: gồm P0.3-1 làm quiz, migration P0.3-1/P0.3-2)
2048283 feat: complete student dashboard and document extraction (S4)
ea8fa59 feat: implement student learning space (S3)
7558302 feat: implement student my courses page (S2)
3ec3c70 feat: implement student course catalog and enrollment (S1)
f5c7454 feat: implement admin course management frontend (P0.2)
2a57122 docs: update P0.2b implementation and project status
7a2e963 feat: add course management, materials, quizzes and student course APIs (P0.2b)
51b119e feat: add P0.2a course schema migrations (ERD v2.2)
fc70fc3 feat: add student/admin roles, admin creation command and password reset (P0.1)
e71d56c docs: add ERD v2.1, database status and Sprint 3 design documents
83a1d53 ci: require PHP 8.4.1, add Pint config and backend GitHub Actions
cdcdb6d feat: implement document text extraction with PDF safety limits (Sprint 3)
44dfda0 feat: implement student document management (Sprint 2)
92757ee feat: integrate frontend authentication with Laravel Sanctum
9c949ac feat: implement backend authentication API
ec54eae chore: add Laravel backend baseline
cc1b984 feat: complete Sprint 1 authentication frontend
619a127 chore: complete Sprint 0 frontend foundation
```

- Hai commit tính năng mới nhất (`7950068` – 38 file backend; `55a10a5` – 22 file frontend + E2E) và commit tài liệu
  này được tạo **local**, **chưa push**. Theo lần kiểm tra gần nhất (02/12, không `fetch`), `main` ahead 2 so với
  `origin/main` trước commit tài liệu; không khẳng định trạng thái remote hiện tại.
- `backend/.github/workflows/tests.yml` là workflow mẫu của Laravel (GitHub không đọc) – **không sửa, không commit
  thay đổi**.

Tóm tắt các giai đoạn chính (chi tiết thiết kế ở `ERD_DATABASE_STATUS.md`):

| Giai đoạn | Nội dung | Commit |
|---|---|---|
| Sprint 0–3 | Nền tảng frontend, xác thực, tài liệu cá nhân, trích xuất nội dung | `619a127` … `cdcdb6d` |
| P0.1 | Vai trò student/admin, `app:create-admin`, quên/đặt lại mật khẩu | `fc70fc3` |
| P0.2a | 9 migration schema khóa học (ERD v2.2) | `51b119e` |
| P0.2b | Backend khóa học, học liệu, quiz khóa học, đăng ký; RC1–RC9 | `7a2e963`, `2a57122` |
| P0.2 FE | Giao diện quản trị khóa học | `f5c7454` |
| S1–S4 | Giao diện sinh viên: danh mục/đăng ký, khóa học của tôi, không gian học tập, dashboard | `3ec3c70` … `2048283` |
| P0.3-1 / P0.3-2 (schema) | Làm quiz khóa học (`submissions` sửa, `submission_answers`), mốc tiến độ, `enrollment_document_progress` | `5f28a62` |
| P0.2c + C1 | AI tạo quiz khóa học; tính tiến độ đăng ký | `b349f30` |
| P2-3 + P0.3-3 | Xác nhận hoàn thành học liệu; xét hoàn thành; cấp/tra cứu chứng chỉ | `7950068`, `55a10a5` |

## 6. Database và migration

| Phạm vi | Trạng thái |
|---|---|
| Mã nguồn | **30 migration** (14 cũ, 9 P0.2a `2026_11_20_*`, 5 P0.3-1/P0.3-2 `2026_11_29_*`, 2 P0.3-3 `2026_12_01_*`); **32 CHECK có tên** (chỉ tạo trên MySQL) |
| `eduai_lms_test` | Quan sát ngày 02/12/2026 (P0.3-3D): **30 migration** (2 migration chứng chỉ chạy ở batch 21, 22), **28 bảng**, có dữ liệu demo (khóa 164, sinh viên 139/140, admin 135, chứng chỉ #2 của enrollment 33). Không chạy lại kiểm tra khi cập nhật tài liệu này |
| `eduai_lms` | **Chưa xác minh** trong đợt kiểm tra P0.3. Lần đọc cuối được ghi nhận (22/11/2026): 23 migration. **Không khẳng định** database chính đã chạy các migration P0.3; không chạy backend hiện tại trên `eduai_lms` khi chưa xác minh (các API khóa học eager load `certificate`) |

- Không có bảng `subjects`: danh sách môn học tổng hợp từ `documents.subject`.
- Sao lưu `eduai_lms` (12/11, 22/11/2026) lưu **ngoài repository** trên máy phát triển.
- Chi tiết bảng, CHECK, quy tắc: `ERD_DATABASE_STATUS.md`.

## 7. Kiểm thử

Kết quả **được báo cáo ở lần chạy trước (02/12/2026, ngay trước commit `7950068` / `55a10a5`)** – không chạy lại khi
cập nhật tài liệu này:

| Hạng mục | Kết quả |
|---|---|
| PHPUnit (SQLite in-memory) | 902/902, 5.724 assertion |
| Pint (`--test`, file backend của commit `7950068`) | PASS |
| ESLint / Prettier `--check src` / `npm run build` | PASS / PASS / PASS |
| E2E mock (9 suite: s1, s1-p2, s2, s3, s4-dashboard, s4-documents, s5-quiz, s6-progress, s7-certificate) | 404/404 |

Kiểm chứng trên MySQL `eduai_lms_test` (P0.3-3D): 2 migration chứng chỉ; 6 CHECK chứng chỉ từ chối đúng dữ liệu sai
(19/19); API chứng chỉ/khóa học (33 kiểm tra, chỉ GET); demo UI thật cấp chứng chỉ #2. E2E mock không gọi backend thật.

## 8. Cấu hình và cách chạy demo

- **Sanctum SPA cookie**: `statefulApi()`; CORS chỉ cho origin `http://localhost:5173`, `supports_credentials = true`;
  session driver `database`, `same_site = lax`. Dùng `localhost`, không dùng `127.0.0.1`.
- **Axios** (`frontend/src/services/http.js`): `baseURL = VITE_API_BASE_URL || http://localhost:8000/api`,
  `withCredentials`, `withXSRFToken`; gọi `/sanctum/csrf-cookie` trước request thay đổi trạng thái; timeout mặc định
  30 giây (request tạo quiz AI đặt timeout riêng).
- **Chạy demo** (frontend `http://localhost:5173`, backend `http://localhost:8000`):
  - Backend phải **ép database `eduai_lms_test`** bằng biến môi trường của tiến trình (không sửa `.env`):
    `DB_CONNECTION=mysql DB_DATABASE=eduai_lms_test DB_URL= LOG_CHANNEL=stderr`, chạy PHP built-in server từ
    `backend/public`: `php -S localhost:8000 -t <backend>/public <backend>/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`.
  - **Không khuyến nghị `php artisan serve`** trong quy trình hiện tại: tiến trình con có thể bỏ biến môi trường ép
    database và dùng database trong `.env`.
  - Frontend: `cd frontend && npm run dev`.
  - PHP built-in server trên Windows xử lý từng request một – request AI dài sẽ chặn request khác.
- **Test**: `phpunit.xml` dùng SQLite `:memory:`; `tests/TestCase.php` **từ chối chạy** nếu không phải SQLite in-memory.
  Luôn chạy bằng `php artisan test`.
- `.env` đang `APP_DEBUG=true` (máy dev) → lỗi JSON kèm stack trace; production phải `false`.
- **CI**: `.github/workflows/backend-tests.yml` (gốc repo) – PHP 8.4.1 và 8.5; lint, test SQLite, Pint.
- PHP (`php.ini` Herd-lite): `upload_max_filesize = 20M`, `post_max_size = 25M` (ghi nhận 18/11, chưa xác minh lại).

## 9. Giới hạn, lỗi tồn tại và rủi ro

### Chức năng chưa triển khai (xem mục 4)
Video tracking, chatbot AI, lộ trình học cá nhân hóa, AI tóm tắt, lịch sử/xem lại quiz, thu hồi/khôi phục chứng chỉ,
dashboard quản trị có số liệu, quiz cá nhân, kế hoạch học, mục tiêu/cảnh báo, thống kê cá nhân.

### Giới hạn đã biết
- AI tạo quiz gọi provider một lần, không retry; provider từng trả 401/429/404/503 khi thử (đều được ánh xạ thành lỗi
  an toàn, không lưu gì). Cần phương án dự phòng khi demo.
- Ngưỡng `video_watch_threshold_percent` chưa được áp dụng (chưa có học liệu video).
- 5 model còn rỗng (`StudyPlan`, `LearningGoal`, `AiRecommendation`, `AiConversation`, `AiMessage`); các bảng
  `ai_*`, `study_plans`, `learning_goals` còn ở dạng cũ (FK cascade).
- Frontend không có `.gitattributes` (`core.autocrlf=true`): checkout có thể đổi file sang CRLF và làm `prettier --check` báo lỗi.

### Lỗi Low còn tồn tại (từ Sprint 2–3, chưa sửa)
- Vùng kéo thả có thể chớp tắt khi rê qua phần tử con (`dragleave`); thả nhiều tệp chỉ lấy tệp đầu, không báo.
- Upload xong khi đang lọc thì bộ lọc bị xóa; đổi bộ lọc hiển thị skeleton thay bảng; không hủy được upload đang chạy.
- Chưa thử DOCX/PPTX thật xuất từ Word/PowerPoint; tên tệp chỉ gồm đuôi (`.pdf`) tạo tiêu đề rỗng.
- Disk `local` bật `serve: true` (an toàn nhờ chữ ký, nhưng không cần dùng).
- Tab "Đăng ký sinh viên" xuống 2 dòng ở màn hình 390px; mục menu đang chọn tương phản ~4.4:1 (giữ theo Stitch).
- `APP_LOCALE=en`: chuỗi `message` tổng của lỗi 422 có đuôi tiếng Anh "(and N more errors)".

### Rủi ro bảo mật cần xử lý trước production (P0.1 – quên/đặt lại mật khẩu)
- **Suy đoán email qua thời gian phản hồi (Low, cố ý hoãn).** `POST /api/auth/forgot-password` luôn trả cùng thông
  báo, nhưng email có tài khoản được gửi thư đồng bộ nên phản hồi chậm hơn. Trước production: đưa thông báo vào queue
  (`QUEUE_CONNECTION=database`, cần `queue:work`) hoặc cân bằng thời gian phản hồi; không để lộ token/email trong
  payload job, `failed_jobs` hay log worker.
- **Token đặt lại mật khẩu trong URL (đã xử lý):** liên kết dạng `/reset-password?email=...#token=...`; token nằm
  trong fragment, trang Vue đọc vào bộ nhớ rồi xóa khỏi thanh địa chỉ.

## 10. Kế hoạch tiếp theo (chưa triển khai – chờ duyệt từng bước)

| Thứ tự | Giai đoạn | Ghi chú |
|---|---|---|
| 1 | **P0.5 – Video Tracking (YouTube)** | Thiết kế đã chốt ở bước P0.5a (chờ duyệt các quyết định D1–D10): 3 migration (`documents` cột video, `video_watch_sessions`, `video_watch_heartbeats`), thời gian xem do server đo, ghi vào `enrollment_document_progress` (`watch_time`), không sửa evaluator/issuer |
| 2 | P0.6 – Chatbot AI theo khóa học | Ngữ cảnh chỉ từ học liệu sinh viên được xem; sửa `ai_conversations`/`ai_messages` |
| 3 | P0.7 – Lộ trình học cá nhân hóa | Lộ trình xác định từ dữ liệu thật; AI chỉ sắp xếp/giải thích |
| – | AI tóm tắt, lịch sử/xem lại quiz, thu hồi/khôi phục chứng chỉ, dashboard quản trị | Theo ưu tiên được duyệt |

Mỗi migration: preflight chỉ đọc → `--pretend` → duyệt → chạy trên `eduai_lms_test`. `eduai_lms` chỉ khi được duyệt riêng.

## 11. Nguyên tắc không được vi phạm

- **Database**: không `migrate:fresh/refresh`, `db:wipe`, rollback, seeder trên MySQL thật; không sửa migration cũ;
  không thêm cột/bảng hay sửa ERD khi chưa được duyệt. Trước mọi migration: kiểm tra database đích bằng
  `SELECT DATABASE()`, số dòng, migrate:status, sao lưu, `--pretend`, chỉ chạy migration đã duyệt.
- **Không tạo/xóa dữ liệu thử nghiệm trong MySQL thật** khi chưa được duyệt; test dùng SQLite in-memory, `Storage::fake()`
  hoặc backend giả lập ngoài repo.
- Không sửa `.env`, cấu hình PHP khi chưa được duyệt; không ghi mật khẩu, API key, `APP_KEY` vào code/tài liệu/Git.
- Không lưu token/mật khẩu vào localStorage/sessionStorage; không dùng Bearer token; không tắt CSRF.
- Không giả lập đăng nhập/upload/AI thành công khi backend chưa xác nhận; dữ liệu mẫu phải có nhãn "Dữ liệu mẫu".
- API AI chỉ gọi từ Laravel; frontend không chứa secret.
- Hai vai trò `student`/`admin`; mọi quyền kiểm tra ở backend; admin không mặc định xem dữ liệu riêng của sinh viên;
  không thêm chức năng ngoài `PROJECT_SCOPE.md`.
- Giữ đúng thiết kế Stitch (màu, font, spacing, layout); không tự thiết kế lại.
- Không cài package khi chưa kiểm tra và giải thích lý do, chưa được duyệt.
- Git: không commit/push khi chưa được yêu cầu; stage bằng danh sách file tường minh (không `git add .`/`-A`); không
  reset/clean/checkout/stash ghi đè; không amend commit cũ; không thêm `Co-Authored-By` khi chưa được yêu cầu; kiểm tra
  file nhạy cảm trước khi commit; không sửa/commit `backend/.github/workflows/tests.yml`.
- Không xóa file khi chưa được phép; khi nghi ngờ rủi ro mất dữ liệu: dừng lại và hỏi.
- Sau mỗi phần việc: chạy build/lint/format/test phù hợp và báo cáo file đã sửa, lệnh đã chạy, kết quả, vấn đề còn lại.
