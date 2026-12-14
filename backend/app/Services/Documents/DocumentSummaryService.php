<?php

namespace App\Services\Documents;

use App\Exceptions\AiGenerationException;
use App\Exceptions\DocumentStateConflictException;
use App\Models\Document;
use App\Services\Ai\OpenAiDocumentSummarizer;
use Illuminate\Support\Facades\Cache;

/**
 * Tóm tắt tài liệu cá nhân bằng AI (AI-SUMMARY) và đọc lại bản đã lưu.
 *
 * - Chỉ tóm tắt tài liệu đã trích xuất văn bản. Quyền sở hữu do controller kiểm tra (ResolvesOwnedDocument).
 * - Kết quả lưu ở documents.summary_text dạng JSON { version, generated_at, model, input_truncated, overview, key_points,
 *   terms }. Tạo lại thì ghi đè bản cũ; AI lỗi thì bản cũ giữ nguyên.
 * - Khóa Cache theo tài liệu: không gọi AI song song cho cùng một tài liệu.
 */
class DocumentSummaryService
{
    private const VERSION = 1;

    private const LOCK_SECONDS = 240;

    public function __construct(private readonly OpenAiDocumentSummarizer $summarizer) {}

    /**
     * @return array<string, mixed>
     *
     * @throws DocumentStateConflictException
     * @throws AiGenerationException
     */
    public function generate(Document $document): array
    {
        if ($document->contentState() !== Document::CONTENT_TEXT) {
            throw DocumentStateConflictException::contentNotReady();
        }

        $lock = Cache::lock("documents:{$document->id}:summary-lock", self::LOCK_SECONDS);
        if (! $lock->get()) {
            throw DocumentStateConflictException::summaryInProgress();
        }

        try {
            $content = (string) Document::query()->whereKey($document->id)->value('content');
            $summary = [
                'version' => self::VERSION,
                'generated_at' => now()->toIso8601String(),
            ] + $this->summarizer->summarize((string) $document->title, $content);

            // Ghi trực tiếp: summary_text không nằm trong $fillable. Tài liệu bị xóa trong lúc chờ AI → không ghi gì.
            $updated = Document::query()->whereKey($document->id)
                ->update(['summary_text' => json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            if ($updated !== 1) {
                abort(404, 'Không tìm thấy tài liệu.');
            }

            return $this->present($summary);
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws DocumentStateConflictException khi chưa có bản tóm tắt
     */
    public function stored(Document $document): array
    {
        $summary = json_decode((string) Document::query()->whereKey($document->id)->value('summary_text'), true);
        if (! is_array($summary) || ! is_string($summary['overview'] ?? null)) {
            throw DocumentStateConflictException::summaryNotReady();
        }

        return $this->present($summary);
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    private function present(array $summary): array
    {
        return [
            'overview' => $summary['overview'],
            'key_points' => $summary['key_points'] ?? [],
            'terms' => $summary['terms'] ?? [],
            'input_truncated' => (bool) ($summary['input_truncated'] ?? false),
            'input_limit' => OpenAiDocumentSummarizer::MAX_INPUT_CHARS,
            'generated_at' => $summary['generated_at'] ?? null,
        ];
    }
}
