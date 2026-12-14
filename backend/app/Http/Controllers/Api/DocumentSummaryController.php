<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ResolvesOwnedDocument;
use App\Http\Controllers\Controller;
use App\Services\Documents\DocumentSummaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tóm tắt AI của tài liệu cá nhân thuộc sinh viên đang đăng nhập (AI-SUMMARY).
 * Lỗi nghiệp vụ và lỗi AI được exception tự trả về dạng { message, code }.
 */
class DocumentSummaryController extends Controller
{
    use ResolvesOwnedDocument;

    public function __construct(private readonly DocumentSummaryService $summaries) {}

    /**
     * GET /api/documents/{document}/summary – bản tóm tắt đã lưu | 409 summary_not_ready
     */
    public function show(Request $request, string $document): JsonResponse
    {
        return response()->json(['data' => $this->summaries->stored($this->findOwnedDocument($request, $document))]);
    }

    /**
     * POST /api/documents/{document}/summary – tạo (hoặc tạo lại) bản tóm tắt bằng AI, chạy đồng bộ
     */
    public function store(Request $request, string $document): JsonResponse
    {
        return response()->json(['data' => $this->summaries->generate($this->findOwnedDocument($request, $document))]);
    }
}
