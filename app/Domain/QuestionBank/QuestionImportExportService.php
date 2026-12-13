<?php

namespace App\Domain\QuestionBank;

use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use App\Policies\QuestionPolicy;
use App\Services\AuditLogger;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * CSV import (full) + XLSX import (ZipArchive/SimpleXML when the zip
 * extension is available in production; graceful error otherwise —
 * no heavy spreadsheet package). Bulk export CSV (UTF-8 BOM for
 * Nepali in Excel) and JSON. Imported questions are always DRAFTS
 * owned by the importer; subjects/topics resolve by slug, never invented.
 */
class QuestionImportExportService
{
    public const COLUMNS = [
        'type', 'subject_slug', 'topic_slug', 'difficulty', 'marks', 'negative_marks',
        'language_mode', 'stem_en', 'stem_ne', 'explanation_en', 'explanation_ne',
        'option1_en', 'option1_ne', 'option2_en', 'option2_ne', 'option3_en', 'option3_ne',
        'option4_en', 'option4_ne', 'option5_en', 'option5_ne', 'option6_en', 'option6_ne',
        'correct_options', 'numeric_answer', 'numeric_tolerance', 'numeric_unit_en', 'numeric_unit_ne',
        'match_left_en', 'match_left_ne', 'match_right_en', 'match_right_ne',
        'tags', 'source_title', 'source_url',
    ];

    public function __construct(
        private QuestionService $questions,
        private DuplicateQuestionService $duplicates,
        private AuditLogger $audit,
        private QuestionPolicy $policy,
    ) {}

    public function templateCsv(): string
    {
        $example = [
            'single_choice', 'general-knowledge', '', 'medium', '1', '0.25', 'bilingual',
            'What is the capital of Nepal?', 'नेपालको राजधानी कुन हो?',
            'Kathmandu is the capital.', 'काठमाडौं राजधानी हो।',
            'Kathmandu', 'काठमाडौं', 'Pokhara', 'पोखरा', 'Biratnagar', 'विराटनगर', 'Lalitpur', 'ललितपुर',
            '', '', '', '', '1', '', '', '', '', '', '', '', '', 'geography|nepal', '', '',
        ];

        return $this->toCsv([self::COLUMNS, $example]);
    }

    /** @return array{imported:int, skipped:int, errors:list<array{row:int,message:string}>} */
    public function import(User $importer, string $path, string $extension): array
    {
        $rows = match (strtolower($extension)) {
            'csv', 'txt' => $this->readCsv($path),
            'xlsx' => $this->readXlsx($path),
            default => throw new RuntimeException('Only .csv and .xlsx files are supported.'),
        };

        $report = ['imported' => 0, 'skipped' => 0, 'errors' => []];
        if ($rows === []) {
            $report['errors'][] = ['row' => 1, 'message' => 'File is empty.'];

            return $report;
        }
        $header = array_map(fn ($h) => trim(mb_strtolower((string) $h)), array_shift($rows));

        foreach ($rows as $index => $raw) {
            $rowNumber = $index + 2; // header is row 1
            if (count(array_filter($raw, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $row = [];
            foreach ($header as $i => $key) {
                $row[$key] = isset($raw[$i]) ? trim((string) $raw[$i]) : '';
            }
            try {
                $this->importRow($importer, $row);
                $report['imported']++;
            } catch (\Throwable $e) {
                $report['skipped']++;
                $report['errors'][] = ['row' => $rowNumber, 'message' => $e->getMessage()];
            }
        }

        $this->audit->log('questions.imported', $importer, null, null, [
            'imported' => $report['imported'], 'skipped' => $report['skipped'],
        ]);

        return $report;
    }

    private function importRow(User $importer, array $row): Question
    {
        $type = $row['type'] ?? '';
        if (! in_array($type, Question::TYPES, true)) {
            throw new RuntimeException("Unknown type '{$type}'.");
        }
        $subject = Subject::where('slug', $row['subject_slug'] ?? '')->first();
        if (! $subject) {
            throw new RuntimeException("Unknown subject_slug '".($row['subject_slug'] ?? '')."'.");
        }
        $topic = null;
        if (! empty($row['topic_slug'])) {
            $topic = Topic::where('subject_id', $subject->id)->where('slug', $row['topic_slug'])->first();
            if (! $topic) {
                throw new RuntimeException("Unknown topic_slug '{$row['topic_slug']}' for subject.");
            }
        }
        $stemEn = $row['stem_en'] ?? '';
        $stemNe = $row['stem_ne'] ?? '';
        if ($stemEn === '' && $stemNe === '') {
            throw new RuntimeException('A stem (stem_en or stem_ne) is required.');
        }

        $found = $this->duplicates->find($subject->id, ['en' => $stemEn, 'ne' => $stemNe]);
        if ($found['exact']->isNotEmpty()) {
            throw new RuntimeException('Duplicate of an existing question in this subject (skipped).');
        }

        $correct = array_filter(array_map('intval', explode(',', $row['correct_options'] ?? '')));
        $options = [];
        for ($i = 1; $i <= 6; $i++) {
            $en = $row["option{$i}_en"] ?? '';
            $ne = $row["option{$i}_ne"] ?? '';
            if ($en === '' && $ne === '') {
                continue;
            }
            $options[] = ['is_correct' => in_array($i, $correct, true), 'translations' => ['en' => $en, 'ne' => $ne]];
        }

        $pairs = [];
        if ($type === 'matching') {
            $leftEn = $this->pipe($row['match_left_en'] ?? '');
            $leftNe = $this->pipe($row['match_left_ne'] ?? '');
            $rightEn = $this->pipe($row['match_right_en'] ?? '');
            $rightNe = $this->pipe($row['match_right_ne'] ?? '');
            $count = max(count($leftEn), count($leftNe), count($rightEn), count($rightNe));
            for ($i = 0; $i < $count; $i++) {
                $pairs[] = [
                    'left_en' => $leftEn[$i] ?? null, 'left_ne' => $leftNe[$i] ?? null,
                    'right_en' => $rightEn[$i] ?? null, 'right_ne' => $rightNe[$i] ?? null,
                ];
            }
            if (count($pairs) < 2) {
                throw new RuntimeException('Matching questions need at least 2 pairs.');
            }
        }

        // Type validation mirrors QuestionRequest.
        if (in_array($type, ['single_choice', 'multiple_select'], true)) {
            if (count($options) < 2) {
                throw new RuntimeException('At least 2 options are required.');
            }
            $correctCount = count(array_filter($options, fn ($o) => $o['is_correct']));
            if ($type === 'single_choice' && $correctCount !== 1) {
                throw new RuntimeException('Single-choice needs exactly 1 correct option.');
            }
            if ($type === 'multiple_select' && $correctCount < 1) {
                throw new RuntimeException('Multiple-select needs at least 1 correct option.');
            }
        }
        if ($type === 'numerical' && ($row['numeric_answer'] ?? '') === '') {
            throw new RuntimeException('numeric_answer is required for numerical questions.');
        }

        $languageMode = $row['language_mode'] ?: (($stemEn !== '' && $stemNe !== '') ? 'bilingual' : ($stemNe !== '' ? 'ne' : 'en'));

        return $this->questions->create($importer, [
            'type' => $type,
            'difficulty' => in_array($row['difficulty'] ?? '', Question::DIFFICULTIES, true) ? $row['difficulty'] : 'medium',
            'marks' => is_numeric($row['marks'] ?? null) ? $row['marks'] : 1,
            'negative_marks' => is_numeric($row['negative_marks'] ?? null) ? $row['negative_marks'] : 0,
            'subject_id' => $subject->id,
            'topic_id' => $topic?->id,
            'visibility' => 'private',
            'language_mode' => $languageMode,
            'numeric_answer' => ($row['numeric_answer'] ?? '') !== '' ? $row['numeric_answer'] : null,
            'numeric_tolerance' => ($row['numeric_tolerance'] ?? '') !== '' ? $row['numeric_tolerance'] : null,
            'numeric_unit_en' => $row['numeric_unit_en'] ?? null,
            'numeric_unit_ne' => $row['numeric_unit_ne'] ?? null,
            'source_title' => $row['source_title'] ?? null,
            'source_url' => $row['source_url'] ?? null,
            'translations' => [
                'en' => ['stem' => $stemEn, 'explanation' => $row['explanation_en'] ?? null],
                'ne' => ['stem' => $stemNe, 'explanation' => $row['explanation_ne'] ?? null],
            ],
            'options' => $options,
            'true_false_answer' => in_array(1, $correct, true),
            'match_pairs' => $pairs,
            'tags' => $this->pipe($row['tags'] ?? ''),
        ], 'Imported');
    }

    /** Export rows; answer keys only when exporter may view them per question. */
    public function exportRows(User $exporter, Collection $questions): array
    {
        $rows = [];
        foreach ($questions as $q) {
            $canKey = $exporter->can('questions.export') && $this->policy->canViewAnswerKey($exporter, $q);
            $row = array_fill_keys(self::COLUMNS, '');
            $row['type'] = $q->type;
            $row['subject_slug'] = $q->subject?->slug ?? '';
            $row['topic_slug'] = $q->topic?->slug ?? '';
            $row['difficulty'] = $q->difficulty;
            $row['marks'] = (string) $q->marks;
            $row['negative_marks'] = (string) $q->negative_marks;
            $row['language_mode'] = $q->language_mode;
            $row['stem_en'] = $q->stem('en') ?? '';
            $row['stem_ne'] = $q->stem('ne') ?? '';
            if ($canKey) {
                $row['explanation_en'] = $q->translations->firstWhere('locale', 'en')?->explanation ?? '';
                $row['explanation_ne'] = $q->translations->firstWhere('locale', 'ne')?->explanation ?? '';
            }
            $correct = [];
            foreach ($q->options->values() as $i => $option) {
                if ($i >= 6) {
                    break;
                }
                $row['option'.($i + 1).'_en'] = $option->body('en') ?? '';
                $row['option'.($i + 1).'_ne'] = $option->body('ne') ?? '';
                if ($canKey && $option->is_correct) {
                    $correct[] = $i + 1;
                }
            }
            $row['correct_options'] = implode(',', $correct);
            if ($canKey && $q->type === 'numerical') {
                $row['numeric_answer'] = (string) $q->numeric_answer;
                $row['numeric_tolerance'] = (string) $q->numeric_tolerance;
            }
            $row['numeric_unit_en'] = $q->numeric_unit_en ?? '';
            $row['numeric_unit_ne'] = $q->numeric_unit_ne ?? '';
            if ($q->type === 'matching') {
                $row['match_left_en'] = $q->matchPairs->pluck('left_en')->implode('|');
                $row['match_left_ne'] = $q->matchPairs->pluck('left_ne')->implode('|');
                if ($canKey) {
                    $row['match_right_en'] = $q->matchPairs->pluck('right_en')->implode('|');
                    $row['match_right_ne'] = $q->matchPairs->pluck('right_ne')->implode('|');
                }
            }
            $row['tags'] = $q->tags->pluck('name_en')->implode('|');
            $row['source_title'] = $q->source_title ?? '';
            $row['source_url'] = $q->source_url ?? '';
            $rows[] = $row;
        }

        return $rows;
    }

    public function exportCsv(User $exporter, Collection $questions): string
    {
        $rows = $this->exportRows($exporter, $questions);
        $this->audit->log('questions.exported', $exporter, null, null, ['count' => count($rows), 'format' => 'csv']);

        // UTF-8 BOM so Excel renders Nepali correctly.
        return "\xEF\xBB\xBF".$this->toCsv([self::COLUMNS, ...array_map(fn ($r) => array_values($r), $rows)]);
    }

    public function exportJson(User $exporter, Collection $questions): string
    {
        $rows = $this->exportRows($exporter, $questions);
        $this->audit->log('questions.exported', $exporter, null, null, ['count' => count($rows), 'format' => 'json']);

        return json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    private function pipe(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode('|', $value)), fn ($v) => $v !== ''));
    }

    private function toCsv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /** @return list<list<string>> */
    private function readCsv(string $path): array
    {
        $rows = [];
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new RuntimeException('Could not read the uploaded file.');
        }
        while (($row = fgetcsv($handle)) !== false) {
            // Strip UTF-8 BOM from first header cell.
            if ($rows === [] && isset($row[0])) {
                $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $row[0]);
            }
            $rows[] = array_map(fn ($v) => (string) $v, $row);
        }
        fclose($handle);

        return $rows;
    }

    /**
     * Minimal XLSX reader (first sheet, shared strings + inline values).
     * Requires the zip extension (available in production PHP builds);
     * locally without it we fail gracefully with a clear message.
     *
     * @return list<list<string>>
     */
    private function readXlsx(string $path): array
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new RuntimeException(
                'XLSX import needs the PHP zip extension, which is not available on this server. Please upload CSV instead.'
            );
        }
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Could not open the XLSX file.');
        }
        $shared = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $doc = simplexml_load_string($xml);
            foreach ($doc->si as $si) {
                $text = '';
                foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                    $text .= (string) $t;
                }
                $shared[] = $text;
            }
        }
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheetXml === false) {
            throw new RuntimeException('No worksheet found in the XLSX file.');
        }
        $sheet = simplexml_load_string($sheetXml);
        $rows = [];
        foreach ($sheet->xpath('//*[local-name()="row"]') ?: [] as $rowEl) {
            $cells = [];
            foreach ($rowEl->xpath('./*[local-name()="c"]') ?: [] as $cell) {
                $ref = (string) $cell['r'];
                $col = 0;
                foreach (str_split(preg_replace('/\d/', '', $ref)) as $ch) {
                    $col = $col * 26 + (ord(strtoupper($ch)) - 64);
                }
                $type = (string) $cell['t'];
                $value = '';
                if ($type === 's') {
                    $value = $shared[(int) $cell->v] ?? '';
                } elseif ($type === 'inlineStr') {
                    foreach ($cell->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                        $value .= (string) $t;
                    }
                } else {
                    $value = (string) $cell->v;
                }
                $cells[$col - 1] = $value;
            }
            if ($cells !== []) {
                $max = max(array_keys($cells));
                $row = [];
                for ($i = 0; $i <= $max; $i++) {
                    $row[] = $cells[$i] ?? '';
                }
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
