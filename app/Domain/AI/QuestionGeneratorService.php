<?php
namespace App\Domain\AI;

use App\Domain\QuestionBank\DuplicateQuestionService;
use App\Domain\QuestionBank\QuestionService;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use RuntimeException;

/**
 * Draft question generation. AI output is parsed + validated, previewed,
 * and only saved (selected items) as DRAFT questions with
 * source=ai_generated and ai_review_required=true. They enter the normal
 * review workflow and are NEVER auto-published. Without an AI key,
 * extractive cloze generation from source text is offered, labeled.
 */
class QuestionGeneratorService
{
    public function __construct(
        private AiService $ai,
        private QuestionService $questions,
        private DuplicateQuestionService $duplicates,
    ) {}

    /** @return list<array> validated draft payloads for preview */
    public function generate(User $user, array $input): array
    {
        $subject = Subject::findOrFail($input['subject_id']);
        $topic = !empty($input['topic_id']) ? Topic::find($input['topic_id']) : null;
        $count = max(1, min(20, (int) ($input['count'] ?? 5)));
        $type = $input['type'] ?? 'single_choice';
        $difficulty = $input['difficulty'] ?? 'medium';
        $sourceText = trim((string) ($input['source_text'] ?? ''));

        if ($this->ai->configured()) {
            $prompt = "Generate {$count} {$difficulty} {$type} exam questions for subject \"{$subject->name_en}\""
                . ($topic ? " topic \"{$topic->name_en}\"" : '')
                . " for Nepali competitive exams. "
                . ($sourceText !== '' ? "Base them ONLY on this source text:\n" . mb_substr($sourceText, 0, 8000) . "\n" : '')
                . 'Respond ONLY with a JSON array: [{"stem_en":"...","stem_ne":"...","explanation_en":"...",'
                . '"options":[{"text_en":"...","text_ne":"...","is_correct":true}]}]. '
                . 'Each question needs 4 options with exactly one correct (single_choice). '
                . 'Do not claim these are official government questions.';
            $raw = $this->ai->chat($user, 'question_generation', [
                ['role' => 'system', 'content' => 'You draft exam questions for human review. Output strict JSON only.'],
                ['role' => 'user', 'content' => $prompt],
            ]);
            $items = json_decode(trim(preg_replace('/^```(json)?|```$/m', '', $raw)), true);
            if (!is_array($items)) {
                throw new RuntimeException('AI returned invalid JSON. Please try again.');
            }
            $mode = 'ai';
        } else {
            if ($sourceText === '') {
                throw new RuntimeException('Basic mode needs source text to generate cloze draft questions, or connect an AI key for full generation.');
            }
            $this->ai->logBasic($user, 'question_generation', $sourceText);
            $items = $this->cloze($sourceText, $count);
            $mode = 'basic';
        }

        $drafts = [];
        foreach (array_slice($items, 0, $count) as $item) {
            $draft = $this->validateItem($item, $type);
            if (!$draft) continue;
            $dup = $this->duplicates->find($subject->id, ['en' => $draft['stem_en'], 'ne' => $draft['stem_ne'] ?? null]);
            $draft['duplicate_warning'] = $dup['exact']->isNotEmpty()
                ? 'Exact duplicate of an existing question'
                : ($dup['similar']->isNotEmpty() ? 'Similar to an existing question' : null);
            $draft['mode'] = $mode;
            $drafts[] = $draft;
        }
        if (!$drafts) {
            throw new RuntimeException('No valid questions could be generated. Please adjust the input and try again.');
        }
        return $drafts;
    }

    private function validateItem($item, string $type): ?array
    {
        if (!is_array($item) || trim((string) ($item['stem_en'] ?? '')) === '') return null;
        $options = [];
        foreach (($item['options'] ?? []) as $o) {
            if (trim((string) ($o['text_en'] ?? '')) === '') continue;
            $options[] = ['text_en' => trim($o['text_en']), 'text_ne' => trim((string) ($o['text_ne'] ?? '')),
                'is_correct' => (bool) ($o['is_correct'] ?? false)];
        }
        if ($type === 'true_false') {
            $correct = collect($options)->firstWhere('is_correct', true);
            return ['stem_en' => trim($item['stem_en']), 'stem_ne' => trim((string) ($item['stem_ne'] ?? '')),
                'explanation_en' => trim((string) ($item['explanation_en'] ?? '')),
                'true_false_answer' => $correct ? stripos($correct['text_en'], 'true') !== false : true,
                'options' => []];
        }
        if (count($options) < 2) return null;
        $correctCount = collect($options)->where('is_correct', true)->count();
        if ($type === 'single_choice' && $correctCount !== 1) return null;
        if ($type === 'multiple_select' && $correctCount < 1) return null;
        return ['stem_en' => trim($item['stem_en']), 'stem_ne' => trim((string) ($item['stem_ne'] ?? '')),
            'explanation_en' => trim((string) ($item['explanation_en'] ?? '')), 'options' => $options];
    }

    /** Extractive cloze drafts from source text (basic mode). */
    private function cloze(string $text, int $count): array
    {
        $sentences = array_values(array_filter(
            preg_split('/(?<=[.!?।])\s+/u', trim(preg_replace('/\s+/u', ' ', $text))) ?: [],
            fn ($s) => mb_strlen(trim($s)) > 40));
        $allTerms = [];
        foreach ($sentences as $s) {
            foreach (preg_split('/[^\p{L}\p{N}]+/u', $s) as $w) {
                if (mb_strlen($w) > 4) $allTerms[] = $w;
            }
        }
        $items = [];
        foreach ($sentences as $s) {
            if (count($items) >= $count) break;
            $words = preg_split('/\s+/u', trim($s));
            $longest = collect($words)->sortByDesc(fn ($w) => mb_strlen(trim($w, '.,;:')))->first();
            $answer = trim((string) $longest, '.,;:');
            if (mb_strlen($answer) < 5) continue;
            $distractors = collect($allTerms)->unique()->reject(fn ($t) => mb_strtolower($t) === mb_strtolower($answer))
                ->shuffle()->take(3)->values();
            if ($distractors->count() < 3) continue;
            $options = $distractors->map(fn ($t) => ['text_en' => $t, 'text_ne' => '', 'is_correct' => false])->all();
            $options[] = ['text_en' => $answer, 'text_ne' => '', 'is_correct' => true];
            shuffle($options);
            $items[] = [
                'stem_en' => 'Fill in the blank: ' . str_replace($longest, '_____', trim($s)),
                'stem_ne' => '', 'explanation_en' => 'Generated from source text — reviewer must verify.',
                'options' => $options,
            ];
        }
        return $items;
    }

    /** Save selected preview drafts as draft questions requiring review. */
    public function saveDrafts(User $user, array $input, array $drafts): array
    {
        $saved = [];
        foreach ($drafts as $draft) {
            $valid = $this->validateItem($draft, $input['type'] ?? 'single_choice');
            if (!$valid) continue;
            $question = $this->questions->create($user, [
                'type' => $input['type'] ?? 'single_choice',
                'difficulty' => $input['difficulty'] ?? 'medium',
                'marks' => $input['marks'] ?? 1,
                'negative_marks' => $input['negative_marks'] ?? 0,
                'subject_id' => $input['subject_id'],
                'topic_id' => $input['topic_id'] ?? null,
                'language_mode' => !empty($valid['stem_ne']) ? 'bilingual' : 'english',
                'visibility' => 'platform',
                'source_title' => 'AI-generated draft — requires human review',
                'true_false_answer' => $valid['true_false_answer'] ?? true,
                'translations' => [
                    'en' => ['stem' => $valid['stem_en'], 'explanation' => $valid['explanation_en'] ?: null],
                    'ne' => ['stem' => $valid['stem_ne'] ?? '', 'explanation' => null],
                ],
                'options' => collect($valid['options'] ?? [])->map(fn ($o) => [
                    'is_correct' => $o['is_correct'],
                    'translations' => ['en' => $o['text_en'], 'ne' => $o['text_ne'] ?? ''],
                ])->all(),
            ], 'AI-generated draft');
            $question->forceFill(['source' => 'ai_generated', 'ai_review_required' => true, 'status' => 'draft'])->save();
            $saved[] = $question->fresh();
        }
        return $saved;
    }
}
