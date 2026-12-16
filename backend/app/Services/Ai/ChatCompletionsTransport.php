<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Gửi một yêu cầu Chat Completions tới endpoint tương thích OpenAI, có MODEL DỰ PHÒNG (AI-FALLBACK).
 *
 * Thứ tự thử: OPENAI_MODEL rồi lần lượt các model trong OPENAI_FALLBACK_MODELS (phân tách bằng dấu phẩy).
 * Chỉ chuyển sang model kế tiếp khi provider trả 429 (hết hạn mức của model đó), 503 (model đang quá tải) hoặc
 * 404 (model đã ngừng phục vụ) – các lỗi này không tạo ra nội dung nên không tốn thêm chi phí. Lỗi khác (401, 400,
 * 500…) và timeout/lỗi kết nối KHÔNG thử model khác (tránh nhân đôi thời gian chờ) – trả nguyên cho nơi gọi xử lý.
 *
 * Không ghi log header Authorization, prompt hay nội dung trả về.
 */
class ChatCompletionsTransport
{
    /** Mã HTTP cho phép thử model dự phòng */
    public const FALLBACK_STATUSES = [404, 429, 503];

    /** Trần số model thử trong một yêu cầu (gồm model chính) */
    public const MAX_MODELS = 4;

    /**
     * Danh sách model theo thứ tự thử (model chính đứng đầu, bỏ trùng và giá trị rỗng).
     *
     * @return list<string>
     */
    public static function models(): array
    {
        $fallbacks = config('services.openai.fallback_models', []);
        if (is_string($fallbacks)) {
            $fallbacks = explode(',', $fallbacks);
        }

        $models = array_map(fn ($model) => trim((string) $model), [config('services.openai.model'), ...(array) $fallbacks]);

        return array_slice(array_values(array_unique(array_filter($models, fn (string $model) => $model !== ''))), 0, self::MAX_MODELS);
    }

    /**
     * Tham số reasoning_effort theo cấu hình (rỗng → không gửi) – dùng cho các yêu cầu cần phản hồi nhanh.
     *
     * @return array{reasoning_effort?: string}
     */
    public static function reasoningOptions(): array
    {
        $effort = trim((string) config('services.openai.reasoning_effort', ''));

        return $effort === '' ? [] : ['reasoning_effort' => $effort];
    }

    /**
     * @param  array<string, mixed>  $body  thân yêu cầu KHÔNG gồm "model" (được điền theo từng lượt thử)
     * @return array{response: Response, model: string} phản hồi cuối cùng và model đã dùng cho phản hồi đó
     *
     * @throws ConnectionException khi timeout/lỗi kết nối (không thử model khác)
     */
    public function post(string $apiKey, string $baseUrl, int $timeout, array $body): array
    {
        $models = self::models();
        $url = rtrim($baseUrl, '/').'/chat/completions';

        foreach ($models as $index => $model) {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->timeout($timeout)
                ->connectTimeout(10)
                ->post($url, ['model' => $model] + $body);

            $hasNext = $index < count($models) - 1;
            if (! $hasNext || ! in_array($response->status(), self::FALLBACK_STATUSES, true)) {
                return ['response' => $response, 'model' => $model];
            }
        }

        // Không tới được đây khi có ít nhất một model; nơi gọi đã kiểm tra OPENAI_MODEL không rỗng.
        throw new \LogicException('Chưa cấu hình model AI.');
    }
}
