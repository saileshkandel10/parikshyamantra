<?php

namespace App\Domain\QuestionBank;

use App\Models\Question;
use Illuminate\Support\Collection;

/**
 * Duplicate detection: exact normalized-stem hash + token (Jaccard)
 * similarity within the same subject. Candidates are returned as models;
 * callers must not leak stems of questions the user cannot view.
 */
class DuplicateQuestionService
{
    public const SIMILARITY_THRESHOLD = 0.85;

    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $text) ?? '';
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';

        return trim($text);
    }

    /** @param array<string, string|null> $stems locale => stem */
    public static function hashFor(array $stems): string
    {
        $parts = [];
        foreach (['en', 'ne'] as $locale) {
            $normalized = self::normalize((string) ($stems[$locale] ?? ''));
            if ($normalized !== '') {
                $parts[] = $locale.':'.$normalized;
            }
        }
        sort($parts);

        return hash('sha256', implode('|', $parts));
    }

    /** @return list<string> */
    public static function tokens(string $text): array
    {
        $normalized = self::normalize($text);

        return $normalized === '' ? [] : array_values(array_unique(explode(' ', $normalized)));
    }

    public static function similarity(string $a, string $b): float
    {
        $ta = self::tokens($a);
        $tb = self::tokens($b);
        if ($ta === [] || $tb === []) {
            return 0.0;
        }
        $intersection = count(array_intersect($ta, $tb));
        $union = count(array_unique([...$ta, ...$tb]));

        return $union === 0 ? 0.0 : $intersection / $union;
    }

    /**
     * @param  array<string, string|null>  $stems
     * @return array{exact: Collection, similar: Collection} each item: ['question'=>Question,'similarity'=>float]
     */
    public function find(int $subjectId, array $stems, ?int $excludeId = null): array
    {
        $hash = self::hashFor($stems);
        $base = Question::query()->where('subject_id', $subjectId)
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->with('translations');

        $exact = (clone $base)->where('duplicate_hash', $hash)->get()
            ->map(fn (Question $q) => ['question' => $q, 'similarity' => 1.0]);

        $exactIds = $exact->map(fn ($i) => $i['question']->id)->all();
        $stemText = implode(' ', array_filter($stems));

        $similar = (clone $base)->whereNotIn('id', $exactIds ?: [0])
            ->latest('id')->limit(500)->get()
            ->map(function (Question $q) use ($stemText) {
                $other = $q->translations->pluck('stem')->implode(' ');

                return ['question' => $q, 'similarity' => self::similarity($stemText, $other)];
            })
            ->filter(fn ($i) => $i['similarity'] >= self::SIMILARITY_THRESHOLD)
            ->sortByDesc('similarity')->values();

        return ['exact' => $exact->values(), 'similar' => $similar];
    }
}
