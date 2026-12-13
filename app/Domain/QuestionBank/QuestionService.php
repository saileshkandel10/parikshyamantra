<?php

namespace App\Domain\QuestionBank;

use App\Models\Question;
use App\Models\Tag;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Question create/update + academic workflow.
 *
 * Normalized payload shape (Form Request and importer both produce it):
 * type, difficulty, marks, negative_marks, subject_id, topic_id,
 * subtopic_id, syllabus_item_id, examination_id, examination_category_id,
 * examination_reference_id, passage_id, organization_id, visibility,
 * language_mode, code, numeric_answer/tolerance/unit_en/unit_ne,
 * source_title/url/year_bs/year_ad,
 * translations: {en:{stem,explanation}, ne:{stem,explanation}},
 * options: [{is_correct, image_path?, translations:{en,ne}}],
 * match_pairs: [{left_en,left_ne,right_en,right_ne}],
 * tags: [names], image_paths: [{path,alt_en,alt_ne}]
 */
class QuestionService
{
    public function __construct(
        private QuestionSnapshotService $snapshots,
        private AuditLogger $audit,
    ) {}

    public function create(User $owner, array $data, ?string $changeNote = null): Question
    {
        return DB::transaction(function () use ($owner, $data, $changeNote) {
            $question = new Question($this->attributes($data));
            $question->created_by = $owner->id;
            $question->status = 'draft';
            $question->current_version = 1;
            $question->duplicate_hash = DuplicateQuestionService::hashFor($this->stems($data));
            $question->save();

            $this->syncContent($question, $data);
            $this->snapshots->recordVersion($question->fresh(), $owner->id, $changeNote ?? 'Created');
            $this->audit->log('questions.created', $owner, $question, null, ['type' => $question->type]);

            return $question->fresh();
        });
    }

    public function update(User $actor, Question $question, array $data, ?string $changeNote = null): Question
    {
        return DB::transaction(function () use ($actor, $question, $data, $changeNote) {
            $wasPublished = $question->status === 'published';
            $question->fill($this->attributes($data));
            $question->duplicate_hash = DuplicateQuestionService::hashFor($this->stems($data));
            $question->current_version = $question->current_version + 1;
            if ($wasPublished) {
                // Published snapshot stays pinned; edited content returns
                // to draft and must pass review again before re-publish.
                $question->status = 'draft';
                $question->submitted_at = null;
                $question->approved_at = null;
            } elseif (in_array($question->status, ['submitted', 'under_review', 'approved'], true) && $question->created_by === $actor->id) {
                // Owner editing content under review restarts the workflow.
                $question->status = 'draft';
                $question->submitted_at = null;
                $question->approved_at = null;
            }
            $question->save();

            $this->syncContent($question, $data);
            $this->snapshots->recordVersion($question->fresh(), $actor->id, $changeNote ?? 'Updated');
            $this->audit->log('questions.updated', $actor, $question, null, [
                'version' => $question->current_version,
                'was_published' => $wasPublished,
            ]);

            return $question->fresh();
        });
    }

    /**
     * Academic workflow: draft -> submitted -> under_review -> approved
     * -> published; reject / request_correction require a comment.
     *
     * @throws ValidationException on invalid transition
     */
    public function transition(User $actor, Question $question, string $action, ?string $comment = null): Question
    {
        $from = $question->status;

        $allowed = [
            'submit' => ['draft', 'correction_requested', 'rejected'],
            'start_review' => ['submitted'],
            'approve' => ['submitted', 'under_review'],
            'reject' => ['submitted', 'under_review'],
            'request_correction' => ['submitted', 'under_review'],
            'publish' => ['approved'],
        ];

        if (! isset($allowed[$action]) || ! in_array($from, $allowed[$action], true)) {
            throw ValidationException::withMessages([
                'action' => "Cannot {$action} a question in status {$from}.",
            ]);
        }
        if (in_array($action, ['reject', 'request_correction'], true) && trim((string) $comment) === '') {
            throw ValidationException::withMessages(['comment' => 'A comment is required for this action.']);
        }

        return DB::transaction(function () use ($actor, $question, $action, $comment, $from) {
            switch ($action) {
                case 'submit':
                    $question->status = 'submitted';
                    $question->submitted_at = now();
                    break;
                case 'start_review':
                    $question->status = 'under_review';
                    break;
                case 'approve':
                    $question->status = 'approved';
                    $question->approved_at = now();
                    break;
                case 'reject':
                    $question->status = 'rejected';
                    break;
                case 'request_correction':
                    $question->status = 'correction_requested';
                    break;
                case 'publish':
                    $question->status = 'published';
                    $question->published_at = now();
                    $version = $question->versions()->where('version_number', $question->current_version)->first();
                    $question->published_version_id = $version?->id;
                    break;
            }
            $question->save();

            if (in_array($action, ['approve', 'reject', 'request_correction'], true)) {
                $review = $question->reviews()
                    ->where('reviewer_id', $actor->id)->where('status', 'assigned')->latest()->first()
                    ?? $question->reviews()->where('status', 'assigned')->latest()->first();
                $reviewStatus = ['approve' => 'approved', 'reject' => 'rejected', 'request_correction' => 'correction_requested'][$action];
                if ($review) {
                    $review->update(['status' => $reviewStatus, 'comment' => $comment, 'reviewed_at' => now()]);
                } else {
                    $question->reviews()->create([
                        'reviewer_id' => $actor->id, 'assigned_by' => $actor->id,
                        'status' => $reviewStatus, 'comment' => $comment, 'reviewed_at' => now(),
                    ]);
                }
            }
            if ($comment !== null && trim($comment) !== '') {
                $question->reviewComments()->create(['user_id' => $actor->id, 'body' => $comment]);
            }

            $this->audit->log("questions.{$action}", $actor, $question,
                ['status' => $from], ['status' => $question->status]);

            return $question->fresh();
        });
    }

    public function assignReviewer(User $actor, Question $question, User $reviewer): void
    {
        DB::transaction(function () use ($actor, $question, $reviewer) {
            $question->reviews()->create([
                'reviewer_id' => $reviewer->id,
                'assigned_by' => $actor->id,
                'status' => 'assigned',
            ]);
            if ($question->status === 'submitted') {
                $question->update(['status' => 'under_review']);
            }
            $this->audit->log('questions.reviewer_assigned', $actor, $question, null, ['reviewer_id' => $reviewer->id]);
        });
    }

    /** @return array<string, string|null> */
    private function stems(array $data): array
    {
        return [
            'en' => $data['translations']['en']['stem'] ?? null,
            'ne' => $data['translations']['ne']['stem'] ?? null,
        ];
    }

    private function attributes(array $data): array
    {
        $keys = [
            'code', 'type', 'difficulty', 'marks', 'negative_marks', 'subject_id', 'topic_id',
            'subtopic_id', 'syllabus_item_id', 'examination_id', 'examination_category_id',
            'passage_id', 'organization_id', 'visibility', 'language_mode',
            'numeric_answer', 'numeric_tolerance', 'numeric_unit_en', 'numeric_unit_ne',
            'source_title', 'source_url', 'source_year_bs', 'source_year_ad',
            'examination_reference_id',
        ];
        $attrs = array_intersect_key($data, array_flip($keys));
        if (($data['type'] ?? null) !== 'numerical') {
            $attrs['numeric_answer'] = null;
            $attrs['numeric_tolerance'] = null;
            $attrs['numeric_unit_en'] = null;
            $attrs['numeric_unit_ne'] = null;
        }

        return $attrs;
    }

    private function syncContent(Question $question, array $data): void
    {
        // Translations
        $question->translations()->delete();
        foreach (['en', 'ne'] as $locale) {
            $stem = trim((string) ($data['translations'][$locale]['stem'] ?? ''));
            if ($stem !== '') {
                $question->translations()->create([
                    'locale' => $locale,
                    'stem' => $stem,
                    'explanation' => $data['translations'][$locale]['explanation'] ?? null,
                ]);
            }
        }

        // Options (true/false auto-generated bilingual options)
        $question->options()->each(fn ($o) => $o->translations()->delete());
        $question->options()->delete();
        $options = $data['options'] ?? [];
        if ($question->type === 'true_false') {
            $correctIsTrue = (bool) ($data['true_false_answer'] ?? true);
            $options = [
                ['is_correct' => $correctIsTrue, 'translations' => ['en' => 'True', 'ne' => 'सत्य']],
                ['is_correct' => ! $correctIsTrue, 'translations' => ['en' => 'False', 'ne' => 'असत्य']],
            ];
        }
        if (in_array($question->type, ['single_choice', 'multiple_select', 'true_false'], true)) {
            foreach (array_values($options) as $i => $option) {
                $created = $question->options()->create([
                    'sort_order' => $i,
                    'is_correct' => (bool) ($option['is_correct'] ?? false),
                    'image_path' => $option['image_path'] ?? null,
                ]);
                foreach (['en', 'ne'] as $locale) {
                    $body = trim((string) ($option['translations'][$locale] ?? ''));
                    if ($body !== '') {
                        $created->translations()->create(['locale' => $locale, 'body' => $body]);
                    }
                }
            }
        }

        // Matching pairs
        $question->matchPairs()->delete();
        if ($question->type === 'matching') {
            foreach (array_values($data['match_pairs'] ?? []) as $i => $pair) {
                $question->matchPairs()->create([
                    'sort_order' => $i,
                    'left_en' => $pair['left_en'] ?? null,
                    'left_ne' => $pair['left_ne'] ?? null,
                    'right_en' => $pair['right_en'] ?? null,
                    'right_ne' => $pair['right_ne'] ?? null,
                ]);
            }
        }

        // Images (paths already stored on private disk by controller/importer)
        if (array_key_exists('image_paths', $data)) {
            $question->images()->delete();
            foreach (array_values($data['image_paths'] ?? []) as $i => $image) {
                if (is_string($image)) {
                    $image = ['path' => $image];
                }
                if (! empty($image['path'])) {
                    $question->images()->create([
                        'path' => $image['path'],
                        'alt_en' => $image['alt_en'] ?? null,
                        'alt_ne' => $image['alt_ne'] ?? null,
                        'sort_order' => $i,
                    ]);
                }
            }
        }

        // Tags (create-on-attach, normalized slug)
        $tagIds = [];
        foreach ($data['tags'] ?? [] as $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            $slug = Str::slug($name) ?: 'tag-'.substr(md5($name), 0, 8);
            $tagIds[] = Tag::firstOrCreate(['slug' => $slug], ['name_en' => $name])->id;
        }
        $question->tags()->sync($tagIds);
    }
}
