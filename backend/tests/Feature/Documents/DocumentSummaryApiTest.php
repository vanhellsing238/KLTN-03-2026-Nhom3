<?php

namespace Tests\Feature\Documents;

use App\Models\Document;
use App\Models\User;
use App\Services\Ai\OpenAiDocumentSummarizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * AI-SUMMARY – tóm tắt tài liệu cá nhân. Provider được giả lập bằng Http::fake – KHÔNG gọi mạng, KHÔNG dùng API key thật.
 */
class DocumentSummaryApiTest extends TestCase
{
    use RefreshDatabase;

    private const OPENAI_URL = 'https://api.openai.test/v1/chat/completions';

    private const SUMMARY = [
        'overview' => 'Tài liệu giới thiệu khóa chính.',
        'key_points' => [['title' => 'Khóa chính', 'description' => 'Xác định duy nhất mỗi dòng.']],
        'terms' => [['term' => 'Primary Key', 'explanation' => 'Khóa chính của bảng.']],
    ];

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.openai.api_key' => 'test-key-not-real',
            'services.openai.model' => 'gemini-test',
            'services.openai.base_url' => 'https://api.openai.test/v1',
            'services.openai.timeout' => 30,
        ]);
        Http::preventStrayRequests();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/documents']);
        $this->student = User::factory()->create();
    }

    private function document(?string $content = 'Khóa chính xác định duy nhất mỗi dòng.', ?User $owner = null): Document
    {
        $document = Document::factory()->for($owner ?? $this->student)->create(['title' => 'Chương 1']);
        Document::query()->whereKey($document->id)->update(['content' => $content]);

        return $document;
    }

    private function fakeAi(mixed $payload): void
    {
        Http::fake([self::OPENAI_URL => Http::response([
            'model' => 'gemini-test-001',
            'choices' => [['finish_reason' => 'stop', 'message' => [
                'role' => 'assistant',
                'content' => is_string($payload) ? $payload : json_encode($payload, JSON_UNESCAPED_UNICODE),
            ]]],
        ])]);
    }

    private function generate(Document $document, ?User $user = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user ?? $this->student, 'web')->postJson("/api/documents/{$document->id}/summary");
    }

    private function stored(Document $document): ?string
    {
        return Document::query()->whereKey($document->id)->value('summary_text');
    }

    public function test_student_generates_and_reads_summary(): void
    {
        $this->fakeAi(self::SUMMARY);
        $document = $this->document();

        $created = $this->generate($document)->assertOk()
            ->assertJsonPath('data.overview', self::SUMMARY['overview'])
            ->assertJsonPath('data.key_points', self::SUMMARY['key_points'])
            ->assertJsonPath('data.terms', self::SUMMARY['terms'])
            ->assertJsonPath('data.input_truncated', false)
            ->json('data');

        $this->assertSame($created, $this->getJson("/api/documents/{$document->id}/summary")->assertOk()->json('data'));
        $this->getJson("/api/documents/{$document->id}")->assertOk()->assertJsonPath('data.has_summary', true);

        $messages = Http::recorded()[0][0]->data()['messages'];
        $this->assertStringContainsString('Khóa chính xác định duy nhất mỗi dòng.', $messages[1]['content']);
        $this->assertStringContainsString('Chương 1', $messages[1]['content']);
    }

    public function test_long_document_is_truncated_and_flagged(): void
    {
        $this->fakeAi(self::SUMMARY);
        $document = $this->document(str_repeat('a', OpenAiDocumentSummarizer::MAX_INPUT_CHARS).'PHẦN CUỐI');

        $this->generate($document)->assertOk()->assertJsonPath('data.input_truncated', true);

        $this->assertStringNotContainsString('PHẦN CUỐI', Http::recorded()[0][0]->data()['messages'][1]['content']);
    }

    /** @return array<string, array{0: string|null}> */
    public static function contentsWithoutText(): array
    {
        return ['chưa trích xuất' => [null], 'không có văn bản' => ['']];
    }

    #[DataProvider('contentsWithoutText')]
    public function test_document_without_text_is_rejected_without_calling_ai(?string $content): void
    {
        Http::fake();

        $this->generate($this->document($content))->assertConflict()->assertJsonPath('code', 'content_not_ready');
        Http::assertNothingSent();
    }

    public function test_summary_not_ready(): void
    {
        $document = $this->document();

        $this->actingAs($this->student, 'web')->getJson("/api/documents/{$document->id}/summary")
            ->assertConflict()->assertJsonPath('code', 'summary_not_ready');
    }

    public function test_only_owner_student_has_access(): void
    {
        Http::fake();
        $document = $this->document();
        $url = "/api/documents/{$document->id}/summary";

        $this->getJson($url)->assertUnauthorized();
        $this->postJson($url)->assertUnauthorized();
        $intruder = User::factory()->create();
        $this->generate($document, $intruder)->assertNotFound();
        $this->getJson($url)->assertNotFound();
        $admin = User::factory()->admin()->create();
        $this->generate($document, $admin)->assertForbidden();
        $this->getJson($url)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_second_request_is_rejected_while_one_is_running(): void
    {
        Http::fake();
        $document = $this->document();
        Cache::lock("documents:{$document->id}:summary-lock", 60)->get();

        $this->generate($document)->assertConflict()->assertJsonPath('code', 'summary_in_progress');
        Http::assertNothingSent();
    }

    /** @return array<string, array{0: \Closure, 1: int, 2: string}> */
    public static function aiFailures(): array
    {
        $answer = fn (string $content, string $finish = 'stop') => Http::response(['choices' => [
            ['finish_reason' => $finish, 'message' => ['role' => 'assistant', 'content' => $content]],
        ]]);

        return [
            'timeout' => [fn () => throw new ConnectionException('timed out'), 504, 'ai_timeout'],
            'quá tải' => [fn () => Http::response([], 429), 503, 'ai_provider_busy'],
            'sai khóa' => [fn () => Http::response(['error' => 'sk-xxx'], 401), 502, 'ai_provider_error'],
            'không phải JSON' => [fn () => $answer('xin chào'), 502, 'ai_invalid_output'],
            'thiếu điểm chính' => [fn () => $answer('{"overview":"a","key_points":[],"terms":[]}'), 502, 'ai_invalid_output'],
            'thiếu tổng quan' => [fn () => $answer('{"overview":" ","key_points":[{"title":"a","description":"b"}],"terms":[]}'), 502, 'ai_invalid_output'],
            'bị cắt' => [fn () => $answer('{"overview":"a"', 'length'), 502, 'ai_invalid_output'],
        ];
    }

    #[DataProvider('aiFailures')]
    public function test_ai_failure_keeps_previous_summary_and_releases_lock(\Closure $response, int $status, string $code): void
    {
        $document = $this->document();
        $previous = json_encode(['version' => 1] + self::SUMMARY, JSON_UNESCAPED_UNICODE);
        Document::query()->whereKey($document->id)->update(['summary_text' => $previous]);
        Http::fake([self::OPENAI_URL => $response]);

        $result = $this->generate($document)->assertStatus($status)->assertJsonPath('code', $code);

        $this->assertStringNotContainsString('sk-xxx', $result->getContent());
        $this->assertSame($previous, $this->stored($document));
        $this->assertTrue(Cache::lock("documents:{$document->id}:summary-lock", 5)->get(), 'Khóa được nhả khi lỗi');
    }

    public function test_invalid_items_are_dropped_and_lists_are_limited(): void
    {
        $point = ['title' => 'A', 'description' => 'B'];
        $this->fakeAi("```json\n".json_encode([
            'overview' => '  Tổng quan  ',
            'key_points' => ['sai', ['title' => 'thiếu mô tả'], ...array_fill(0, 20, $point)],
            'terms' => 'sai kiểu',
        ], JSON_UNESCAPED_UNICODE)."\n```");

        $this->generate($this->document())->assertOk()
            ->assertJsonPath('data.overview', 'Tổng quan')
            ->assertJsonPath('data.key_points', array_fill(0, OpenAiDocumentSummarizer::MAX_KEY_POINTS, $point))
            ->assertJsonPath('data.terms', []);
    }

    public function test_generation_is_throttled(): void
    {
        $this->fakeAi(self::SUMMARY);
        $document = $this->document();
        for ($i = 0; $i < 5; $i++) {
            $this->generate($document)->assertOk();
        }

        $this->generate($document)->assertTooManyRequests();
        Http::assertSentCount(5);
    }
}
