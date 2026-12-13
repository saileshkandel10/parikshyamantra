<?php

namespace App\Domain\QuestionBank;

use App\Models\Question;
use App\Models\User;
use App\Policies\QuestionPolicy;

/**
 * Inertia prop serialization. Answer keys (is_correct, match pairing,
 * numeric answer, explanation) are stripped unless the user passes
 * QuestionPolicy::canViewAnswerKey(). Never expose keys to others.
 */
class QuestionSerializer
{
    public function __construct(private QuestionPolicy $policy) {}

    public function listItem(Question $q, string $portal): array
    {
        return [
            'id' => $q->id,
            'uuid' => $q->uuid,
            'code' => $q->code,
            'type' => $q->type,
            'status' => $q->status,
            'difficulty' => $q->difficulty,
            'marks' => (string) $q->marks,
            'negative_marks' => (string) $q->negative_marks,
            'stem_en' => $q->stem('en'),
            'stem_ne' => $q->stem('ne'),
            'subject' => $q->subject?->only(['id', 'name_en', 'name_ne', 'slug']),
            'topic' => $q->topic?->only(['id', 'name_en', 'name_ne']),
            'owner' => $q->creator?->only(['id', 'name']),
            'tags' => $q->tags->pluck('name_en')->values()->all(),
            'current_version' => $q->current_version,
            'has_unpublished_changes' => $q->hasUnpublishedChanges(),
            'updated_at' => $q->updated_at?->toDateTimeString(),
            'show_url' => route("{$portal}.questions.show", $q->id),
        ];
    }

    public function detail(User $user, Question $q, string $portal): array
    {
        $canKey = $this->policy->canViewAnswerKey($user, $q);

        $translations = [];
        foreach ($q->translations as $t) {
            $translations[$t->locale] = [
                'stem' => $t->stem,
                'explanation' => $canKey ? $t->explanation : null,
            ];
        }

        $options = $q->options->map(function ($o) use ($canKey, $portal, $q) {
            $row = [
                'id' => $o->id,
                'sort_order' => $o->sort_order,
                'translations' => $o->translations->mapWithKeys(fn ($t) => [$t->locale => $t->body])->all(),
                'image_url' => $o->image_path ? route("{$portal}.questions.option-image", [$q->id, $o->id]) : null,
                'image_path' => $o->image_path,
            ];
            if ($canKey) {
                $row['is_correct'] = (bool) $o->is_correct;
            }

            return $row;
        })->values()->all();

        $data = [
            ...$this->listItem($q, $portal),
            'language_mode' => $q->language_mode,
            'visibility' => $q->visibility,
            'organization_id' => $q->organization_id,
            'subject_id' => $q->subject_id,
            'topic_id' => $q->topic_id,
            'subtopic_id' => $q->subtopic_id,
            'syllabus_item_id' => $q->syllabus_item_id,
            'examination_id' => $q->examination_id,
            'examination_category_id' => $q->examination_category_id,
            'examination_reference_id' => $q->examination_reference_id,
            'passage_id' => $q->passage_id,
            'passage' => $q->passage?->only(['id', 'title_en', 'title_ne', 'body_en', 'body_ne', 'source_title', 'source_url']),
            'translations' => $translations,
            'options' => $options,
            'images' => $q->images->map(fn ($i) => [
                'id' => $i->id,
                'path' => $i->path,
                'alt_en' => $i->alt_en,
                'alt_ne' => $i->alt_ne,
                'url' => route("{$portal}.questions.image", [$q->id, $i->id]),
            ])->values()->all(),
            'source_title' => $q->source_title,
            'source_url' => $q->source_url,
            'source_year_bs' => $q->source_year_bs,
            'source_year_ad' => $q->source_year_ad,
            'numeric_unit_en' => $q->numeric_unit_en,
            'numeric_unit_ne' => $q->numeric_unit_ne,
            'can_view_answer_key' => $canKey,
            'published_version_id' => $q->published_version_id,
            'submitted_at' => $q->submitted_at?->toDateTimeString(),
            'published_at' => $q->published_at?->toDateTimeString(),
        ];

        if ($q->type === 'matching') {
            if ($canKey) {
                $data['match_pairs'] = $q->matchPairs->map(fn ($p) => $p->only(
                    ['id', 'sort_order', 'left_en', 'left_ne', 'right_en', 'right_ne']
                ))->values()->all();
            } else {
                // Pairing itself is the answer key: expose sides separately.
                $data['match_lefts'] = $q->matchPairs->map(fn ($p) => $p->only(['left_en', 'left_ne']))->values()->all();
                $data['match_rights'] = $q->matchPairs
                    ->sortBy(fn ($p) => $p->right_en ?? $p->right_ne)
                    ->map(fn ($p) => $p->only(['right_en', 'right_ne']))->values()->all();
            }
        }

        if ($canKey && $q->type === 'numerical') {
            $data['numeric_answer'] = $q->numeric_answer !== null ? (string) $q->numeric_answer : null;
            $data['numeric_tolerance'] = $q->numeric_tolerance !== null ? (string) $q->numeric_tolerance : null;
        }
        if ($canKey && $q->type === 'true_false') {
            $data['true_false_answer'] = (bool) $q->options->first()?->is_correct;
        }

        return $data;
    }
}
