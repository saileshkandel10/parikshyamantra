<?php

namespace Tests\Feature\QuestionBank;

use App\Domain\Identity\Roles;
use App\Domain\QuestionBank\DuplicateQuestionService;
use App\Domain\QuestionBank\QuestionService;
use App\Domain\QuestionBank\QuestionSnapshotService;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QuestionBankTest extends TestCase
{
    use RefreshDatabase;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = Subject::factory()->create(['slug' => 'general-knowledge']);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'type' => 'single_choice',
            'difficulty' => 'medium',
            'marks' => 1,
            'negative_marks' => 0.25,
            'subject_id' => $this->subject->id,
            'visibility' => 'private',
            'language_mode' => 'bilingual',
            'translations' => [
                'en' => ['stem' => 'What is the capital of Nepal?', 'explanation' => 'Kathmandu explanation secret'],
                'ne' => ['stem' => 'नेपालको राजधानी कुन हो?', 'explanation' => 'काठमाडौं व्याख्या'],
            ],
            'options' => [
                ['is_correct' => true, 'translations' => ['en' => 'Kathmandu', 'ne' => 'काठमाडौं']],
                ['is_correct' => false, 'translations' => ['en' => 'Pokhara', 'ne' => 'पोखरा']],
            ],
            'tags' => ['Geography', 'Nepal'],
        ], $overrides);
    }

    private function createQuestion(User $owner, array $overrides = []): Question
    {
        return app(QuestionService::class)->create($owner, $this->payload($overrides));
    }

    public function test_teacher_creates_single_choice_with_version_tags_and_audit(): void
    {
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);

        $response = $this->actingAs($teacher)->post(route('teacher.questions.store'), $this->payload());
        $response->assertSessionHasNoErrors()->assertRedirect();

        $question = Question::firstOrFail();
        $this->assertSame('draft', $question->status);
        $this->assertSame(1, $question->current_version);
        $this->assertSame(2, $question->translations()->count());
        $this->assertSame(1, $question->options()->where('is_correct', true)->count());
        $this->assertSame(2, $question->tags()->count());
        $this->assertSame(1, $question->versions()->count());
        $this->assertTrue(AuditLog::where('action', 'questions.created')->exists());

        $this->actingAs($teacher)->get(route('teacher.questions.index'))
            ->assertOk()->assertInertia(fn (Assert $p) => $p->component('QuestionBank/Index')->has('questions.data', 1));
        $this->actingAs($teacher)->get(route('teacher.questions.show', $question->id))
            ->assertOk()->assertSee('Kathmandu explanation secret', false);
    }

    public function test_validation_for_each_type(): void
    {
        $teacher = $this->makeUser(Roles::EXTERNAL_TEACHER);

        // Single-choice: two correct rejected.
        $bad = $this->payload();
        $bad['options'][1]['is_correct'] = true;
        $this->actingAs($teacher)->post(route('teacher.questions.store'), $bad)
            ->assertSessionHasErrors('options');

        // Multiple-select: zero correct rejected, two correct accepted.
        $multi = $this->payload(['type' => 'multiple_select',
            'translations' => ['en' => ['stem' => 'Which are rivers of Nepal?'], 'ne' => ['stem' => 'नेपालका नदीहरू कुन हुन्?']]]);
        $multi['options'][0]['is_correct'] = false;
        $this->actingAs($teacher)->post(route('teacher.questions.store'), $multi)
            ->assertSessionHasErrors('options');
        $multi['options'][0]['is_correct'] = true;
        $multi['options'][1]['is_correct'] = true;
        $this->actingAs($teacher)->post(route('teacher.questions.store'), $multi)->assertSessionHasNoErrors();

        // True/false auto bilingual options.
        $this->actingAs($teacher)->post(route('teacher.questions.store'), $this->payload([
            'type' => 'true_false', 'options' => [], 'true_false_answer' => false,
            'translations' => ['en' => ['stem' => 'Pokhara is the capital.'], 'ne' => ['stem' => 'पोखरा राजधानी हो।']],
        ]))->assertSessionHasNoErrors();
        $tf = Question::where('type', 'true_false')->firstOrFail();
        $this->assertSame(['True', 'False'], $tf->options->map(fn ($o) => $o->body('en'))->all());
        $this->assertSame('असत्य', $tf->options[1]->body('ne'));
        $this->assertTrue((bool) $tf->options[1]->is_correct);

        // Matching needs >=2 pairs.
        $this->actingAs($teacher)->post(route('teacher.questions.store'), $this->payload([
            'type' => 'matching', 'options' => [],
            'match_pairs' => [['left_en' => 'A', 'right_en' => '1']],
            'translations' => ['en' => ['stem' => 'Match them'], 'ne' => ['stem' => 'मिलाउनुहोस्']],
        ]))->assertSessionHasErrors('match_pairs');
        $this->actingAs($teacher)->post(route('teacher.questions.store'), $this->payload([
            'type' => 'matching', 'options' => [],
            'match_pairs' => [
                ['left_en' => 'Kathmandu', 'left_ne' => 'काठमाडौं', 'right_en' => 'Bagmati', 'right_ne' => 'बागमती'],
                ['left_en' => 'Pokhara', 'left_ne' => 'पोखरा', 'right_en' => 'Gandaki', 'right_ne' => 'गण्डकी'],
            ],
            'translations' => ['en' => ['stem' => 'Match city to province'], 'ne' => ['stem' => 'सहर र प्रदेश मिलाउनुहोस्']],
        ]))->assertSessionHasNoErrors();

        // Numerical needs answer; tolerance stored.
        $this->actingAs($teacher)->post(route('teacher.questions.store'), $this->payload([
            'type' => 'numerical', 'options' => [],
            'translations' => ['en' => ['stem' => 'How many provinces?'], 'ne' => ['stem' => 'कति प्रदेश छन्?']],
        ]))->assertSessionHasErrors('numeric_answer');
        $this->actingAs($teacher)->post(route('teacher.questions.store'), $this->payload([
            'type' => 'numerical', 'options' => [], 'numeric_answer' => 7, 'numeric_tolerance' => 0,
            'translations' => ['en' => ['stem' => 'How many provinces are there?'], 'ne' => ['stem' => 'कति प्रदेश छन्?']],
        ]))->assertSessionHasNoErrors();
    }

    public function test_bilingual_and_mapping_chain_validation(): void
    {
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);

        $missingNe = $this->payload();
        $missingNe['translations']['ne']['stem'] = '';
        $this->actingAs($teacher)->post(route('teacher.questions.store'), $missingNe)
            ->assertSessionHasErrors('translations');

        $otherSubject = Subject::factory()->create();
        $foreignTopic = Topic::factory()->create(['subject_id' => $otherSubject->id]);
        $this->actingAs($teacher)->post(route('teacher.questions.store'),
            $this->payload(['topic_id' => $foreignTopic->id]))
            ->assertSessionHasErrors('topic_id');
    }

    public function test_workflow_review_publish_and_version_immutability(): void
    {
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);
        $reviewer = $this->makeUser(Roles::QUESTION_REVIEWER);
        $manager = $this->makeUser(Roles::EXAMINATION_MANAGER);
        $question = $this->createQuestion($teacher);

        // Invalid transition: publish from draft.
        $this->actingAs($manager)->post(route('admin.questions.transition', $question->id), ['action' => 'publish'])
            ->assertForbidden(); // policy: publish only from approved

        $this->actingAs($teacher)->post(route('teacher.questions.transition', $question->id), ['action' => 'submit'])
            ->assertSessionHasNoErrors();
        $this->assertSame('submitted', $question->fresh()->status);

        // Unassigned reviewer cannot see or act.
        $this->actingAs($reviewer)->get(route('admin.questions.show', $question->id))->assertForbidden();
        $this->actingAs($reviewer)->post(route('admin.questions.transition', $question->id), ['action' => 'approve'])
            ->assertForbidden();
        $this->actingAs($reviewer)->get(route('admin.questions.review-queue'))
            ->assertInertia(fn (Assert $p) => $p->has('questions.data', 0));

        // Manager assigns reviewer -> under_review, queue shows it.
        $this->actingAs($manager)->post(route('admin.questions.assign-reviewer', $question->id),
            ['reviewer_id' => $reviewer->id])->assertSessionHasNoErrors();
        $this->assertSame('under_review', $question->fresh()->status);
        $this->actingAs($reviewer)->get(route('admin.questions.review-queue'))
            ->assertInertia(fn (Assert $p) => $p->has('questions.data', 1));

        // Reject/correction require comment.
        $this->actingAs($reviewer)->post(route('admin.questions.transition', $question->id),
            ['action' => 'request_correction'])->assertSessionHasErrors('comment');
        $this->actingAs($reviewer)->post(route('admin.questions.transition', $question->id),
            ['action' => 'request_correction', 'comment' => 'Fix the Nepali stem.'])->assertSessionHasNoErrors();
        $this->assertSame('correction_requested', $question->fresh()->status);

        // Owner edits + resubmits, reviewer approves, manager publishes.
        $edited = $this->payload();
        $edited['translations']['en']['stem'] = 'What is the capital city of Nepal?';
        $this->actingAs($teacher)->post(route('teacher.questions.update', $question->id), $edited)
            ->assertSessionHasNoErrors();
        $this->actingAs($teacher)->post(route('teacher.questions.transition', $question->id), ['action' => 'submit']);
        $this->actingAs($reviewer)->post(route('admin.questions.transition', $question->id),
            ['action' => 'approve', 'comment' => 'Looks good.'])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('admin.questions.transition', $question->id), ['action' => 'publish'])
            ->assertSessionHasNoErrors();

        $question->refresh();
        $this->assertSame('published', $question->status);
        $this->assertNotNull($question->published_version_id);
        $publishedVersionId = $question->published_version_id;
        $attempt = app(QuestionSnapshotService::class)->snapshotForAttempt($question);
        $this->assertSame('What is the capital city of Nepal?', $attempt['snapshot']['translations']['en']['stem']);
        $this->assertTrue($attempt['snapshot']['options'][0]['is_correct']);

        // Editing published question: new draft version, published snapshot unchanged.
        $edited2 = $this->payload();
        $edited2['translations']['en']['stem'] = 'Name the capital of Nepal.';
        $this->actingAs($teacher)->post(route('teacher.questions.update', $question->id), $edited2)
            ->assertSessionHasNoErrors();
        $question->refresh();
        $this->assertSame('draft', $question->status);
        $this->assertSame($publishedVersionId, $question->published_version_id);
        $this->assertTrue($question->hasUnpublishedChanges());
        $attemptAfter = app(QuestionSnapshotService::class)->snapshotForAttempt($question);
        $this->assertSame('What is the capital city of Nepal?', $attemptAfter['snapshot']['translations']['en']['stem']);

        // Versions are immutable.
        $version = $question->versions()->first();
        $this->expectException(\LogicException::class);
        $version->update(['change_note' => 'tamper']);
    }

    public function test_teacher_isolation_student_blocked_and_answer_keys_hidden(): void
    {
        $owner = $this->makeUser(Roles::INTERNAL_TEACHER);
        $other = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $student = $this->makeUser(Roles::STUDENT);
        $question = $this->createQuestion($owner);

        $this->actingAs($other)->get(route('teacher.questions.show', $question->id))->assertForbidden();
        $this->actingAs($other)->get(route('teacher.questions.index'))
            ->assertInertia(fn (Assert $p) => $p->has('questions.data', 0));

        // Student has no portal access to question bank at all.
        $this->actingAs($student)->get('/teacher/questions')->assertForbidden();
        $this->actingAs($student)->get('/admin/questions')->assertForbidden();

        // Organization-visible question: member can view but NOT the answer key.
        $org = Organization::factory()->create();
        $org->members()->attach($owner->id, ['membership_role' => 'teacher', 'status' => 'active']);
        $org->members()->attach($other->id, ['membership_role' => 'teacher', 'status' => 'active']);
        $orgQuestion = $this->createQuestion($owner, [
            'visibility' => 'organization', 'organization_id' => $org->id,
            'translations' => ['en' => ['stem' => 'Org question stem?', 'explanation' => 'top secret explanation'],
                'ne' => ['stem' => 'संस्था प्रश्न?']],
        ]);
        $response = $this->actingAs($other)->get(route('teacher.questions.show', $orgQuestion->id));
        $response->assertOk();
        $response->assertDontSee('top secret explanation', false);
        $response->assertDontSee('"is_correct":true', false);

        // Non-member teacher of another org: forbidden.
        $outsider = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $this->actingAs($outsider)->get(route('teacher.questions.show', $orgQuestion->id))->assertForbidden();
    }

    public function test_duplicate_detection_exact_block_override_and_similar(): void
    {
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);
        $this->createQuestion($teacher);

        // Exact duplicate blocked.
        $this->actingAs($teacher)->post(route('teacher.questions.store'), $this->payload())
            ->assertSessionHasErrors('translations');
        // Override works and is audited.
        $this->actingAs($teacher)->post(route('teacher.questions.store'),
            [...$this->payload(), 'confirm_duplicate' => true])->assertSessionHasNoErrors();
        $this->assertTrue(AuditLog::where('action', 'questions.duplicate_override')->exists());

        // Similar detection service.
        $found = app(DuplicateQuestionService::class)->find($this->subject->id, [
            'en' => 'What is the capital of Nepal exactly?', 'ne' => 'नेपालको राजधानी कुन हो?',
        ]);
        $this->assertTrue($found['similar']->isNotEmpty() || $found['exact']->isNotEmpty());

        // Check endpoint does not leak other teachers' private stems.
        $other = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $response = $this->actingAs($other)->postJson(route('teacher.questions.check-duplicates'), [
            'subject_id' => $this->subject->id,
            'stem_en' => 'What is the capital of Nepal?',
            'stem_ne' => 'नेपालको राजधानी कुन हो?',
        ]);
        $response->assertOk()->assertJsonPath('exact_count', 2);
        $this->assertStringNotContainsString('capital of Nepal', $response->getContent());
    }

    public function test_import_csv_report_and_export_scope_and_keys(): void
    {
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);
        $other = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $this->createQuestion($other, [
            'translations' => ['en' => ['stem' => 'Other teacher private question?'], 'ne' => ['stem' => 'अर्को प्रश्न?']],
        ]);

        $csv = implode("\n", [
            'type,subject_slug,difficulty,marks,negative_marks,language_mode,stem_en,stem_ne,explanation_en,option1_en,option1_ne,option2_en,option2_ne,correct_options,tags',
            'single_choice,general-knowledge,easy,1,0,bilingual,Which is the longest river of Nepal?,नेपालको सबैभन्दा लामो नदी कुन हो?,Karnali,Karnali,कर्णाली,Koshi,कोशी,1,rivers|nepal',
            'single_choice,unknown-subject,easy,1,0,en,Bad subject row?,,,A,,B,,1,',
            'single_choice,general-knowledge,easy,1,0,bilingual,Which is the longest river of Nepal?,नेपालको सबैभन्दा लामो नदी कुन हो?,,Karnali,कर्णाली,Koshi,कोशी,1,',
            'numerical,general-knowledge,medium,2,0,en,How many districts in Nepal?,,,,,,,,,',
        ]);
        $file = UploadedFile::fake()->createWithContent('questions.csv', $csv);

        $this->actingAs($teacher)->post(route('teacher.questions.import.store'), ['file' => $file])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('import_report', fn ($r) => $r['imported'] === 1 && $r['skipped'] === 3);

        $imported = Question::where('created_by', $teacher->id)->firstOrFail();
        $this->assertSame('draft', $imported->status);
        $this->assertTrue(AuditLog::where('action', 'questions.imported')->exists());

        // Template downloads.
        $this->actingAs($teacher)->get(route('teacher.questions.import.template'))
            ->assertOk()->assertSee('subject_slug', false);

        // Export: teacher exports own only, with keys; other teacher's question absent.
        $export = $this->actingAs($teacher)->get(route('teacher.questions.export', ['format' => 'csv']));
        $export->assertOk();
        $export->assertSee('longest river', false);
        $export->assertDontSee('Other teacher private', false);

        $json = $this->actingAs($teacher)->get(route('teacher.questions.export', ['format' => 'json']));
        $json->assertOk()->assertSee('correct_options', false);
        $this->assertTrue(AuditLog::where('action', 'questions.exported')->exists());

        // XLSX without zip extension: graceful error (or success if ext present).
        if (! class_exists(\ZipArchive::class)) {
            $xlsx = UploadedFile::fake()->createWithContent('q.xlsx', 'not-a-zip');
            $this->actingAs($teacher)->post(route('teacher.questions.import.store'), ['file' => $xlsx])
                ->assertSessionHasErrors('file');
        }
    }

    public function test_image_upload_private_serving_and_passage(): void
    {
        Storage::fake('private');
        $teacher = $this->makeUser(Roles::INTERNAL_TEACHER);
        $other = $this->makeUser(Roles::EXTERNAL_TEACHER);

        // Passage create + attach.
        $this->actingAs($teacher)->post(route('teacher.passages.store'), [
            'title_en' => 'River passage', 'title_ne' => 'नदी अनुच्छेद',
            'body_en' => 'The Karnali is a long river.', 'body_ne' => 'कर्णाली लामो नदी हो।',
        ])->assertSessionHasNoErrors();
        $passageId = \App\Models\QuestionPassage::firstOrFail()->id;

        $payload = $this->payload(['passage_id' => $passageId]);
        $payload['images'] = [UploadedFile::fake()->create('diagram.jpg', 20, 'image/jpeg')];
        $payload['option_images'] = [0 => UploadedFile::fake()->create('opt.png', 10, 'image/png')];

        $this->actingAs($teacher)->post(route('teacher.questions.store'), $payload)
            ->assertSessionHasNoErrors();
        $question = Question::firstOrFail();
        $this->assertSame($passageId, $question->passage_id);
        $image = $question->images()->firstOrFail();
        Storage::disk('private')->assertExists($image->path);
        $option = $question->options()->firstOrFail();
        $this->assertNotNull($option->image_path);

        // Owner can fetch; other teacher cannot.
        $this->actingAs($teacher)->get(route('teacher.questions.image', [$question->id, $image->id]))->assertOk();
        $this->actingAs($other)->get(route('teacher.questions.image', [$question->id, $image->id]))->assertForbidden();
        $this->actingAs($teacher)->get(route('teacher.questions.option-image', [$question->id, $option->id]))->assertOk();
        $this->actingAs($other)->get(route('teacher.questions.option-image', [$question->id, $option->id]))->assertForbidden();
    }

    public function test_permissions_seeded_and_reviewer_cannot_create(): void
    {
        $this->seedRoles();
        // 60 through Phase 7 + 5 institution permissions in Phase 8.
        $this->assertSame(75, \Spatie\Permission\Models\Permission::count()); // +6 Phase 10 content/communication

        $reviewer = $this->makeUser(Roles::QUESTION_REVIEWER);
        $this->actingAs($reviewer)->post(route('admin.questions.store'), $this->payload())->assertForbidden();
        $this->actingAs($reviewer)->get(route('admin.questions.create'))->assertForbidden();

        $assistant = $this->makeUser(Roles::ASSISTANT_TEACHER);
        $question = $this->createQuestion($assistant);
        // Assistant cannot publish/review.
        $this->actingAs($assistant)->post(route('teacher.questions.transition', $question->id), ['action' => 'publish'])
            ->assertForbidden();
    }
}
