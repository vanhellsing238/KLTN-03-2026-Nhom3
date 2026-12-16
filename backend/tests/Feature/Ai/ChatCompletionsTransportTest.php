<?php

namespace Tests\Feature\Ai;

use App\Exceptions\AiGenerationException;
use App\Services\Ai\ChatCompletionsTransport;
use App\Services\Ai\OpenAiQuizGenerator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * AI-FALLBACK – thử model dự phòng (OPENAI_FALLBACK_MODELS) khi model chính trả 429/503/404.
 * Provider được giả lập bằng Http::fake, không gọi AI thật.
 */
class ChatCompletionsTransportTest extends TestCase
{
    private const URL = 'https://api.openai.test/v1/chat/completions';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.openai.api_key' => 'test-key-not-real',
            'services.openai.model' => 'model-main',
            'services.openai.base_url' => 'https://api.openai.test/v1',
            'services.openai.timeout' => 30,
            'services.openai.fallback_models' => 'model-b, model-c',
        ]);
    }

    /** Fake trả mã HTTP theo từng model; ghi lại thứ tự model đã gọi */
    private function fakeByModel(array $statusByModel, array &$calls): void
    {
        Http::fake([self::URL => function (Request $request) use ($statusByModel, &$calls) {
            $model = $request->data()['model'];
            $calls[] = $model;
            $status = $statusByModel[$model] ?? 200;

            return Http::response($status === 200 ? ['model' => $model, 'choices' => [[
                'message' => ['content' => '{"ok":true}'], 'finish_reason' => 'stop',
            ]]] : ['error' => ['message' => 'x']], $status);
        }]);
    }

    public function test_models_list_primary_first_trims_and_dedupes(): void
    {
        config(['services.openai.fallback_models' => ' model-b ,, model-main, model-c, model-d, model-e ']);

        $this->assertSame(['model-main', 'model-b', 'model-c', 'model-d'], ChatCompletionsTransport::models());
    }

    public function test_models_list_without_fallbacks_is_primary_only(): void
    {
        config(['services.openai.fallback_models' => '']);

        $this->assertSame(['model-main'], ChatCompletionsTransport::models());
    }

    public function test_primary_success_does_not_call_fallbacks(): void
    {
        $calls = [];
        $this->fakeByModel([], $calls);

        $result = app(ChatCompletionsTransport::class)->post('k', 'https://api.openai.test/v1', 30, ['messages' => []]);

        $this->assertSame(['model-main'], $calls);
        $this->assertSame('model-main', $result['model']);
        $this->assertSame(200, $result['response']->status());
    }

    public static function fallbackStatuses(): array
    {
        return ['429 hết hạn mức' => [429], '503 quá tải' => [503], '404 model ngừng phục vụ' => [404]];
    }

    #[DataProvider('fallbackStatuses')]
    public function test_falls_back_on_429_503_and_404(int $status): void
    {
        $calls = [];
        $this->fakeByModel(['model-main' => $status], $calls);

        $result = app(ChatCompletionsTransport::class)->post('k', 'https://api.openai.test/v1', 30, ['messages' => []]);

        $this->assertSame(['model-main', 'model-b'], $calls);
        $this->assertSame('model-b', $result['model']);
        $this->assertSame(200, $result['response']->status());
    }

    public function test_returns_last_error_when_all_models_are_busy(): void
    {
        $calls = [];
        $this->fakeByModel(['model-main' => 503, 'model-b' => 429, 'model-c' => 503], $calls);

        $result = app(ChatCompletionsTransport::class)->post('k', 'https://api.openai.test/v1', 30, ['messages' => []]);

        $this->assertSame(['model-main', 'model-b', 'model-c'], $calls);
        $this->assertSame(503, $result['response']->status());
    }

    public static function nonFallbackStatuses(): array
    {
        return ['400' => [400], '401' => [401], '500' => [500]];
    }

    #[DataProvider('nonFallbackStatuses')]
    public function test_other_errors_do_not_fall_back(int $status): void
    {
        $calls = [];
        $this->fakeByModel(['model-main' => $status], $calls);

        $result = app(ChatCompletionsTransport::class)->post('k', 'https://api.openai.test/v1', 30, ['messages' => []]);

        $this->assertSame(['model-main'], $calls);
        $this->assertSame($status, $result['response']->status());
    }

    public function test_timeout_does_not_fall_back(): void
    {
        $calls = 0;
        Http::fake([self::URL => function () use (&$calls) {
            $calls++;
            throw new ConnectionException('cURL error 28: Operation timed out');
        }]);

        try {
            app(ChatCompletionsTransport::class)->post('k', 'https://api.openai.test/v1', 30, ['messages' => []]);
            $this->fail('Expected ConnectionException');
        } catch (ConnectionException) {
            $this->assertSame(1, $calls);
        }
    }

    public function test_quiz_generator_uses_fallback_and_reports_used_model(): void
    {
        $calls = [];
        $this->fakeByModel(['model-main' => 429], $calls);

        $result = app(OpenAiQuizGenerator::class)->generate('Tiêu đề', 'Nội dung', 5);

        $this->assertSame(['model-main', 'model-b'], $calls);
        $this->assertSame('model-b', $result['model']);
        $this->assertSame(['ok' => true], $result['payload']);
    }

    public function test_quiz_generator_reports_busy_when_every_model_is_busy(): void
    {
        $calls = [];
        $this->fakeByModel(['model-main' => 503, 'model-b' => 503, 'model-c' => 429], $calls);

        $this->expectException(AiGenerationException::class);
        $this->expectExceptionMessage('quá tải');

        app(OpenAiQuizGenerator::class)->generate('Tiêu đề', 'Nội dung', 5);
    }

    public function test_reasoning_options_follow_config_and_are_omitted_when_empty(): void
    {
        config(['services.openai.reasoning_effort' => 'low']);
        $this->assertSame(['reasoning_effort' => 'low'], ChatCompletionsTransport::reasoningOptions());

        config(['services.openai.reasoning_effort' => ' ']);
        $this->assertSame([], ChatCompletionsTransport::reasoningOptions());
    }
}
