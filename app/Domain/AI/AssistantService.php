<?php
namespace App\Domain\AI;

use App\Domain\Student\RecommendationService;
use App\Domain\Student\StudentAnalyticsService;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\StudentExamGoal;
use App\Models\User;

/**
 * Context-aware study assistant. Guardrails:
 * - refuses help with questions from an ACTIVE in-progress attempt
 * - every response carries the not-an-official-answer disclaimer
 * - basic mode is rule-based over real platform data and labeled as such
 */
class AssistantService
{
    public function __construct(
        private AiService $ai,
        private StudentAnalyticsService $analytics,
        private RecommendationService $recommendations,
    ) {}

    public function context(User $user): array
    {
        $goals = StudentExamGoal::where('user_id', $user->id)->with(['examination:id,name_en', 'category:id,name_en'])
            ->orderByDesc('is_primary')->get()
            ->map(fn ($g) => ['label' => $g->label(), 'target_date' => $g->target_date?->toDateString(),
                'is_primary' => (bool) $g->is_primary])->all();
        $summary = $this->analytics->summary($user);
        return [
            'goals' => $goals,
            'weak_topics' => $this->analytics->weakTopics($user, 3, 5),
            'revision_due' => $this->analytics->revisionDue($user),
            'average_score' => $summary['average_score'],
            'tests_attempted' => $summary['tests_attempted'],
            'study_streak' => $summary['study_streak'],
            'enrolled_courses' => Enrollment::where('user_id', $user->id)->whereIn('status', ['active', 'completed'])
                ->with('course:id,title_en')->get()->map(fn ($e) => $e->course?->title_en)->filter()->values()->all(),
            'has_active_attempt' => ExamAttempt::where('user_id', $user->id)->where('status', 'in_progress')
                ->where('expires_at', '>', now())->exists(),
        ];
    }

    /** Does the message look like it asks about a live exam question? */
    public function asksAboutActiveExam(User $user, string $message): bool
    {
        $active = ExamAttempt::where('user_id', $user->id)->where('status', 'in_progress')
            ->where('expires_at', '>', now())->with('questions')->first();
        if (!$active) return false;
        $lower = mb_strtolower($message);
        foreach (['this question', 'current question', 'exam question', 'answer to', 'which option', 'correct option', 'यो प्रश्न', 'उत्तर के'] as $needle) {
            if (str_contains($lower, $needle)) return true;
        }
        // Overlap with stems of questions in the active attempt.
        foreach ($active->questions as $aq) {
            $stem = mb_strtolower((string) data_get($aq->snapshot, 'translations.en.stem', data_get($aq->snapshot, 'stem_en', '')));
            if (mb_strlen($stem) > 25 && str_contains($lower, mb_substr($stem, 0, 40))) return true;
        }
        return false;
    }

    public function reply(User $user, AiConversation $conversation, string $message): AiMessage
    {
        $disclaimer = config('ai.disclaimer');
        if ($this->asksAboutActiveExam($user, $message)) {
            $text = "I can't help with questions from your exam that's currently in progress — that would be unfair to other candidates. Finish and submit the attempt first; afterwards I can explain every question with the released answer key.\n\n" . $disclaimer;
            return $conversation->messages()->create(['role' => 'assistant', 'content' => $text,
                'mode' => $this->ai->mode(), 'meta' => ['refused_active_exam' => true]]);
        }

        $context = $this->context($user);
        if ($this->ai->configured()) {
            $history = $conversation->messages()->latest('id')->limit(10)->get()->reverse()
                ->map(fn ($m) => ['role' => $m->role, 'content' => $m->content])->values()->all();
            $system = "You are the ParikshyaMantra study assistant for Nepali exam preparation. "
                . "Help with study plans, concept explanations and revision strategy. "
                . "Never claim an answer is an official government answer; always advise verifying with official sources. "
                . "Reply in the same language as the student (English or Nepali). "
                . "Student context (real platform data): " . json_encode($context);
            $text = $this->ai->chat($user, 'assistant', array_merge(
                [['role' => 'system', 'content' => $system]], $history,
                [['role' => 'user', 'content' => $message]]));
            $mode = 'ai';
        } else {
            $this->ai->logBasic($user, 'assistant', $message);
            $text = $this->basicReply($user, $message, $context);
            $mode = 'basic';
        }
        if (!str_contains($text, 'not an official government answer')) {
            $text .= "\n\n" . $disclaimer;
        }
        return $conversation->messages()->create(['role' => 'assistant', 'content' => $text, 'mode' => $mode]);
    }

    /** Rule-based basic mode over real data — never pretends to be an LLM. */
    private function basicReply(User $user, string $message, array $context): string
    {
        $lower = mb_strtolower($message);
        $lines = [];
        $recs = $this->recommendations->forUser($user, 3);

        if (str_contains($lower, 'weak') || str_contains($lower, 'कमजोर')) {
            if ($context['weak_topics']) {
                $lines[] = 'Your weakest topics from real attempt data:';
                foreach ($context['weak_topics'] as $t) {
                    $lines[] = "- {$t['label']} ({$t['subject']}): {$t['accuracy']}% accuracy over {$t['attempted']} questions";
                }
                $lines[] = 'Focus revision there first, then re-attempt a practice test.';
            } else {
                $lines[] = 'Not enough attempt data yet to detect weak topics (need at least 3 attempted questions per topic). Take a practice test first.';
            }
        } elseif (str_contains($lower, 'revise') || str_contains($lower, 'revision') || str_contains($lower, 'दोहोर')) {
            if ($context['revision_due']) {
                $lines[] = 'Topics due for spaced revision now:';
                foreach (array_slice($context['revision_due'], 0, 5) as $t) {
                    $lines[] = "- {$t['topic']} ({$t['subject']}): {$t['accuracy']}% accuracy, {$t['days_overdue']} day(s) overdue";
                }
            } else {
                $lines[] = 'Nothing is due for revision right now based on your attempt history.';
            }
        } elseif (str_contains($lower, 'plan') || str_contains($lower, 'schedule') || str_contains($lower, 'योजना')) {
            $goal = $context['goals'][0] ?? null;
            $lines[] = $goal
                ? "Your primary goal is {$goal['label']}" . ($goal['target_date'] ? " with target date {$goal['target_date']}" : '') . '. Use the Study Planner to generate a day-by-day plan from your weak topics and syllabus.'
                : 'Set an exam goal first (My examinations), then use the Study Planner to generate a day-by-day plan.';
            $lines[] = 'Open: /student/planner';
        } elseif (str_contains($lower, 'score') || str_contains($lower, 'progress') || str_contains($lower, 'प्रगति')) {
            $lines[] = "You have attempted {$context['tests_attempted']} test(s)"
                . ($context['average_score'] !== null ? " with an average score of {$context['average_score']}%" : '')
                . " and a {$context['study_streak']}-day study streak.";
            $lines[] = 'Full breakdown: /student/analytics';
        } else {
            $goal = $context['goals'][0] ?? null;
            $lines[] = 'I am in basic mode (rule-based, using your real platform data). I can help with: weak topics, revision due, study planning, and progress.';
            if ($goal) $lines[] = "Your current goal: {$goal['label']}.";
            if ($context['weak_topics']) {
                $t = $context['weak_topics'][0];
                $lines[] = "Right now your weakest topic is {$t['label']} at {$t['accuracy']}% accuracy — start there.";
            }
        }

        foreach (['tests' => 'Recommended tests', 'materials' => 'Recommended materials', 'courses' => 'Recommended courses'] as $key => $label) {
            if (!empty($recs[$key])) {
                $lines[] = $label . ':';
                foreach ($recs[$key] as $r) {
                    $title = $r['item']->title_en ?? $r['item']->name_en ?? 'Item';
                    $lines[] = "- {$title}" . ($r['reason'] ? " ({$r['reason']})" : '');
                }
            }
        }
        return implode("\n", $lines);
    }
}
