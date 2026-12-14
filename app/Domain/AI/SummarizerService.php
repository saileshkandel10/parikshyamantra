<?php
namespace App\Domain\AI;

use App\Models\User;

/**
 * Notes summarization: AI when configured, otherwise extractive
 * (sentence scoring by term frequency) — always labeled by mode.
 */
class SummarizerService
{
    public function __construct(private AiService $ai) {}

    /** @return array{summary:string,key_points:list<string>,flashcards:list<array>,self_check:list<array>,mode:string} */
    public function summarize(User $user, string $text): array
    {
        $text = trim($text);
        if ($this->ai->configured()) {
            $prompt = "Summarize these study notes for exam revision. Respond ONLY with JSON: "
                . '{"summary":"...","key_points":["..."],"flashcards":[{"question":"...","answer":"..."}],'
                . '"self_check":[{"question":"...","options":["a","b","c","d"],"answer_index":0}]}'
                . "\nNotes:\n" . mb_substr($text, 0, 12000);
            $raw = $this->ai->chat($user, 'summarization', [
                ['role' => 'system', 'content' => 'You summarize study notes. Never present content as an official government answer.'],
                ['role' => 'user', 'content' => $prompt],
            ]);
            $json = json_decode(trim(preg_replace('/^```(json)?|```$/m', '', $raw)), true);
            if (is_array($json) && !empty($json['summary'])) {
                return [
                    'summary' => (string) $json['summary'],
                    'key_points' => array_values(array_filter(array_map('strval', $json['key_points'] ?? []))),
                    'flashcards' => array_values($json['flashcards'] ?? []),
                    'self_check' => array_values($json['self_check'] ?? []),
                    'mode' => 'ai',
                ];
            }
            // Parse failure: fall through to extractive, labeled basic.
        }
        $this->ai->logBasic($user, 'summarization', $text);
        return $this->extractive($text) + ['mode' => 'basic'];
    }

    public function extractive(string $text): array
    {
        $sentences = preg_split('/(?<=[.!?।])\s+/u', trim(preg_replace('/\s+/u', ' ', $text))) ?: [];
        $sentences = array_values(array_filter(array_map('trim', $sentences), fn ($s) => mb_strlen($s) > 25));
        if (!$sentences) {
            return ['summary' => mb_substr($text, 0, 500), 'key_points' => [], 'flashcards' => [], 'self_check' => []];
        }
        // Term frequency scoring.
        $freq = [];
        foreach ($sentences as $s) {
            foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s)) as $w) {
                if (mb_strlen($w) > 3) $freq[$w] = ($freq[$w] ?? 0) + 1;
            }
        }
        $scored = [];
        foreach ($sentences as $i => $s) {
            $score = 0; $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s));
            foreach ($words as $w) if (mb_strlen($w) > 3) $score += $freq[$w] ?? 0;
            $scored[] = ['i' => $i, 's' => $s, 'score' => $score / max(1, count($words))];
        }
        $top = collect($scored)->sortByDesc('score')->take(max(3, (int) ceil(count($sentences) / 4)));
        $summary = $top->sortBy('i')->pluck('s')->implode(' ');
        $keyPoints = $top->take(8)->pluck('s')->values()->all();

        // Flashcards: cloze-style from key sentences (longest term blanked).
        $flashcards = [];
        foreach (array_slice($keyPoints, 0, 6) as $s) {
            $words = preg_split('/\s+/u', $s);
            $longest = collect($words)->sortByDesc(fn ($w) => mb_strlen($w))->first();
            if ($longest && mb_strlen($longest) > 4) {
                $flashcards[] = ['question' => str_replace($longest, '_____', $s), 'answer' => trim($longest, '.,;:')];
            }
        }
        // Self-check MCQs from flashcards with distractor terms.
        $terms = collect($flashcards)->pluck('answer')->unique()->values();
        $selfCheck = [];
        foreach ($flashcards as $i => $card) {
            $distractors = $terms->reject(fn ($t) => $t === $card['answer'])->shuffle()->take(3)->values()->all();
            if (count($distractors) < 3) break;
            $options = $distractors;
            $pos = $i % 4;
            array_splice($options, $pos, 0, [$card['answer']]);
            $selfCheck[] = ['question' => $card['question'], 'options' => $options, 'answer_index' => $pos];
        }
        return ['summary' => $summary, 'key_points' => $keyPoints, 'flashcards' => $flashcards, 'self_check' => $selfCheck];
    }
}
