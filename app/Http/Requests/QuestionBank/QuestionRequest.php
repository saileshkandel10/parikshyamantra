<?php

namespace App\Http\Requests\QuestionBank;

use App\Models\Question;
use App\Models\Subtopic;
use App\Models\Topic;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class QuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // controllers authorize via QuestionPolicy
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(Question::TYPES)],
            'code' => ['nullable', 'string', 'max:64', Rule::unique('questions', 'code')->ignore($this->route('question'))],
            'difficulty' => ['required', Rule::in(Question::DIFFICULTIES)],
            'marks' => ['required', 'numeric', 'min:0', 'max:1000'],
            'negative_marks' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'topic_id' => ['nullable', 'exists:topics,id'],
            'subtopic_id' => ['nullable', 'exists:subtopics,id'],
            'syllabus_item_id' => ['nullable', 'exists:syllabus_items,id'],
            'examination_id' => ['nullable', 'exists:examinations,id'],
            'examination_category_id' => ['nullable', 'exists:examination_categories,id'],
            'examination_reference_id' => ['nullable', 'exists:examination_references,id'],
            'passage_id' => ['nullable', 'exists:question_passages,id'],
            'organization_id' => ['nullable', 'exists:organizations,id'],
            'visibility' => ['required', Rule::in(['private', 'organization', 'platform'])],
            'language_mode' => ['required', Rule::in(['en', 'ne', 'bilingual'])],
            'translations' => ['required', 'array'],
            'translations.en.stem' => ['nullable', 'string', 'max:10000'],
            'translations.ne.stem' => ['nullable', 'string', 'max:10000'],
            'translations.en.explanation' => ['nullable', 'string', 'max:10000'],
            'translations.ne.explanation' => ['nullable', 'string', 'max:10000'],
            'options' => ['nullable', 'array', 'max:10'],
            'options.*.is_correct' => ['nullable', 'boolean'],
            'options.*.translations.en' => ['nullable', 'string', 'max:2000'],
            'options.*.translations.ne' => ['nullable', 'string', 'max:2000'],
            'options.*.image_path' => ['nullable', 'string', 'max:255'],
            'true_false_answer' => ['nullable', 'boolean'],
            'match_pairs' => ['nullable', 'array', 'max:20'],
            'match_pairs.*.left_en' => ['nullable', 'string', 'max:1000'],
            'match_pairs.*.left_ne' => ['nullable', 'string', 'max:1000'],
            'match_pairs.*.right_en' => ['nullable', 'string', 'max:1000'],
            'match_pairs.*.right_ne' => ['nullable', 'string', 'max:1000'],
            'numeric_answer' => ['nullable', 'numeric'],
            'numeric_tolerance' => ['nullable', 'numeric', 'min:0'],
            'numeric_unit_en' => ['nullable', 'string', 'max:64'],
            'numeric_unit_ne' => ['nullable', 'string', 'max:64'],
            'source_title' => ['nullable', 'string', 'max:255'],
            'source_url' => ['nullable', 'url', 'max:2048'],
            'source_year_bs' => ['nullable', 'string', 'max:16'],
            'source_year_ad' => ['nullable', 'integer', 'min:1900', 'max:2200'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:64'],
            'confirm_duplicate' => ['nullable', 'boolean'],
            'change_note' => ['nullable', 'string', 'max:255'],
            // Images: extension+mime checked (no gd locally for dimension rules).
            'images' => ['nullable', 'array', 'max:5'],
            'images.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
            'option_images' => ['nullable', 'array'],
            'option_images.*' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
            'existing_images' => ['nullable', 'array'],
            'existing_images.*.path' => ['string', 'max:255'],
            'existing_images.*.alt_en' => ['nullable', 'string', 'max:255'],
            'existing_images.*.alt_ne' => ['nullable', 'string', 'max:255'],
            'image_alts' => ['nullable', 'array'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $type = $this->input('type');
            $mode = $this->input('language_mode');
            $stemEn = trim((string) $this->input('translations.en.stem', ''));
            $stemNe = trim((string) $this->input('translations.ne.stem', ''));

            if ($stemEn === '' && $stemNe === '') {
                $v->errors()->add('translations', 'A question stem is required in at least one language.');
            }
            if ($mode === 'bilingual' && ($stemEn === '' || $stemNe === '')) {
                $v->errors()->add('translations', 'Bilingual mode requires both English and Nepali stems.');
            }
            if ($mode === 'en' && $stemEn === '') {
                $v->errors()->add('translations.en.stem', 'English stem is required.');
            }
            if ($mode === 'ne' && $stemNe === '') {
                $v->errors()->add('translations.ne.stem', 'Nepali stem is required.');
            }

            // Mapping chain: topic ∈ subject, subtopic ∈ topic.
            if ($this->filled('topic_id')) {
                $topic = Topic::find($this->input('topic_id'));
                if ($topic && (int) $topic->subject_id !== (int) $this->input('subject_id')) {
                    $v->errors()->add('topic_id', 'Topic does not belong to the selected subject.');
                }
            }
            if ($this->filled('subtopic_id')) {
                $subtopic = Subtopic::find($this->input('subtopic_id'));
                if ($subtopic && (int) $subtopic->topic_id !== (int) $this->input('topic_id')) {
                    $v->errors()->add('subtopic_id', 'Subtopic does not belong to the selected topic.');
                }
            }
            if ($this->input('visibility') === 'organization' && ! $this->filled('organization_id')) {
                $v->errors()->add('organization_id', 'Select an organization for organization visibility.');
            }
            if ($this->filled('organization_id') && ! $this->user()->isCentralAdmin()
                && ! $this->user()->belongsToOrganization((int) $this->input('organization_id'))) {
                $v->errors()->add('organization_id', 'You are not an active member of that organization.');
            }

            $options = collect($this->input('options', []))
                ->filter(fn ($o) => trim((string) ($o['translations']['en'] ?? '')) !== ''
                    || trim((string) ($o['translations']['ne'] ?? '')) !== '');
            $correct = $options->filter(fn ($o) => ! empty($o['is_correct']))->count();

            if (in_array($type, ['single_choice', 'multiple_select'], true)) {
                if ($options->count() < 2) {
                    $v->errors()->add('options', 'At least 2 options are required.');
                }
                if ($type === 'single_choice' && $correct !== 1) {
                    $v->errors()->add('options', 'Single-choice questions need exactly 1 correct option.');
                }
                if ($type === 'multiple_select' && $correct < 1) {
                    $v->errors()->add('options', 'Multiple-select questions need at least 1 correct option.');
                }
            }
            if ($type === 'matching') {
                $pairs = collect($this->input('match_pairs', []))
                    ->filter(fn ($p) => (trim((string) ($p['left_en'] ?? '')) !== '' || trim((string) ($p['left_ne'] ?? '')) !== '')
                        && (trim((string) ($p['right_en'] ?? '')) !== '' || trim((string) ($p['right_ne'] ?? '')) !== ''));
                if ($pairs->count() < 2) {
                    $v->errors()->add('match_pairs', 'Matching questions need at least 2 complete pairs.');
                }
            }
            if ($type === 'numerical' && ! $this->filled('numeric_answer')) {
                $v->errors()->add('numeric_answer', 'Numeric answer is required.');
            }
        });
    }

    /** Normalized payload for QuestionService (files handled by controller). */
    public function payload(): array
    {
        $data = $this->validated();
        unset($data['images'], $data['option_images'], $data['existing_images'], $data['image_alts'], $data['confirm_duplicate']);
        $data['options'] = collect($data['options'] ?? [])
            ->filter(fn ($o) => trim((string) ($o['translations']['en'] ?? '')) !== ''
                || trim((string) ($o['translations']['ne'] ?? '')) !== '')
            ->values()->all();
        $data['match_pairs'] = collect($data['match_pairs'] ?? [])
            ->filter(fn ($p) => (trim((string) ($p['left_en'] ?? '')) !== '' || trim((string) ($p['left_ne'] ?? '')) !== '')
                && (trim((string) ($p['right_en'] ?? '')) !== '' || trim((string) ($p['right_ne'] ?? '')) !== ''))
            ->values()->all();

        return $data;
    }
}
