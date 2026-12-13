<?php

namespace App\Domain\QuestionBank;

use App\Models\Question;
use App\Models\QuestionVersion;

/**
 * Immutable version snapshots.
 *
 * HISTORICAL-ATTEMPT RULE: every content create/edit writes a new
 * question_versions row with the FULL content snapshot. Publishing pins
 * published_version_id. Editing a published question creates a new draft
 * version; the published snapshot never changes. Future exam attempts
 * must store snapshotForAttempt() output (version id + hash + snapshot)
 * so historical results preserve the exact question and answer key even
 * after later edits.
 */
class QuestionSnapshotService
{
    /** Full content snapshot array for the question's current state. */
    public function buildSnapshot(Question $question): array
    {
        $question->loadMissing([
            'translations', 'options.translations', 'matchPairs', 'images',
            'tags', 'passage', 'subject', 'topic', 'subtopic',
        ]);

        return [
            'uuid' => $question->uuid,
            'code' => $question->code,
            'type' => $question->type,
            'difficulty' => $question->difficulty,
            'marks' => (string) $question->marks,
            'negative_marks' => (string) $question->negative_marks,
            'language_mode' => $question->language_mode,
            'visibility' => $question->visibility,
            'organization_id' => $question->organization_id,
            'mapping' => [
                'subject_id' => $question->subject_id,
                'topic_id' => $question->topic_id,
                'subtopic_id' => $question->subtopic_id,
                'syllabus_item_id' => $question->syllabus_item_id,
                'examination_id' => $question->examination_id,
                'examination_category_id' => $question->examination_category_id,
                'examination_reference_id' => $question->examination_reference_id,
            ],
            'translations' => $question->translations->mapWithKeys(fn ($t) => [
                $t->locale => ['stem' => $t->stem, 'explanation' => $t->explanation],
            ])->all(),
            'options' => $question->options->map(fn ($o) => [
                'sort_order' => $o->sort_order,
                'is_correct' => (bool) $o->is_correct,
                'image_path' => $o->image_path,
                'translations' => $o->translations->mapWithKeys(fn ($t) => [$t->locale => $t->body])->all(),
            ])->values()->all(),
            'match_pairs' => $question->matchPairs->map(fn ($p) => [
                'sort_order' => $p->sort_order,
                'left_en' => $p->left_en, 'left_ne' => $p->left_ne,
                'right_en' => $p->right_en, 'right_ne' => $p->right_ne,
            ])->values()->all(),
            'numeric' => [
                'answer' => $question->numeric_answer !== null ? (string) $question->numeric_answer : null,
                'tolerance' => $question->numeric_tolerance !== null ? (string) $question->numeric_tolerance : null,
                'unit_en' => $question->numeric_unit_en,
                'unit_ne' => $question->numeric_unit_ne,
            ],
            'images' => $question->images->map(fn ($i) => [
                'path' => $i->path, 'alt_en' => $i->alt_en, 'alt_ne' => $i->alt_ne, 'sort_order' => $i->sort_order,
            ])->values()->all(),
            'tags' => $question->tags->pluck('slug')->values()->all(),
            'passage' => $question->passage ? [
                'id' => $question->passage->id,
                'title_en' => $question->passage->title_en,
                'title_ne' => $question->passage->title_ne,
                'body_en' => $question->passage->body_en,
                'body_ne' => $question->passage->body_ne,
                'source_title' => $question->passage->source_title,
                'source_url' => $question->passage->source_url,
            ] : null,
            'source' => [
                'title' => $question->source_title,
                'url' => $question->source_url,
                'year_bs' => $question->source_year_bs,
                'year_ad' => $question->source_year_ad,
            ],
        ];
    }

    public function contentHash(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Write the next immutable version for the question's current content. */
    public function recordVersion(Question $question, ?int $createdBy, ?string $changeNote = null): QuestionVersion
    {
        $snapshot = $this->buildSnapshot($question);

        return QuestionVersion::create([
            'question_id' => $question->id,
            'version_number' => $question->current_version,
            'snapshot' => $snapshot,
            'content_hash' => $this->contentHash($snapshot),
            'change_note' => $changeNote,
            'created_by' => $createdBy,
            'created_at' => now(),
        ]);
    }

    /**
     * The exact published content a future attempt must preserve.
     *
     * @return array{question_id:int, question_uuid:string, version_id:int, version_number:int, content_hash:string, snapshot:array}|null
     */
    public function snapshotForAttempt(Question $question): ?array
    {
        $version = $question->publishedVersion;
        if ($version === null) {
            return null;
        }

        return [
            'question_id' => $question->id,
            'question_uuid' => $question->uuid,
            'version_id' => $version->id,
            'version_number' => $version->version_number,
            'content_hash' => $version->content_hash,
            'snapshot' => $version->snapshot,
        ];
    }
}
