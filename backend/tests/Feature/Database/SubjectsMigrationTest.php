<?php

namespace Tests\Feature\Database;

use App\Models\Course;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * MÔN-HỌC-1 – migration documents.subject_id: tạo môn từ tài liệu cá nhân có sẵn và gán liên kết (SQLite :memory:).
 */
class SubjectsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_08_000002_add_subject_id_to_documents_table.php';

    private function migration(): Migration
    {
        return require base_path(self::MIGRATION);
    }

    public function test_backfill_groups_personal_documents_by_owner_and_name(): void
    {
        $this->migration()->down();
        $this->assertFalse(Schema::hasColumn('documents', 'subject_id'));

        $an = User::factory()->create();
        $binh = User::factory()->create();
        $a1 = Document::factory()->for($an)->create(['subject' => 'CSDL']);
        $a2 = Document::factory()->for($an)->create(['subject' => '  CSDL ']);
        $a3 = Document::factory()->for($an)->create(['subject' => 'Toán']);
        $a3->delete(); // tài liệu đã xóa mềm vẫn được gán môn
        $b1 = Document::factory()->for($binh)->create(['subject' => 'CSDL']);
        $material = Document::factory()->courseMaterial(Course::factory()->published()->create()->id)->create();

        $this->migration()->up();

        $subjectOf = fn (Document $document) => DB::table('documents')->where('id', $document->id)->value('subject_id');
        $nameOf = fn (?int $id) => DB::table('subjects')->where('id', $id)->value('name');

        $this->assertSame(3, DB::table('subjects')->count());
        $this->assertSame($subjectOf($a1), $subjectOf($a2));
        $this->assertSame('CSDL', $nameOf($subjectOf($a1)));
        $this->assertSame('Toán', $nameOf($subjectOf($a3)));
        $this->assertNotSame($subjectOf($a1), $subjectOf($b1));
        $this->assertSame($binh->id, DB::table('subjects')->where('id', $subjectOf($b1))->value('user_id'));
        $this->assertNull($subjectOf($material), 'Học liệu khóa học không gắn môn cá nhân');
        // Cột chữ giữ nguyên
        $this->assertSame('  CSDL ', DB::table('documents')->where('id', $a2->id)->value('subject'));
    }
}
