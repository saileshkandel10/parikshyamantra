<?php
namespace Tests\Feature\Commerce;

use App\Domain\Finance\CartService;
use App\Domain\Finance\CheckoutService;
use App\Domain\Finance\EntitlementService;
use App\Domain\Finance\FinanceSettings;
use App\Domain\Finance\Gateways\EsewaGateway;
use App\Domain\Finance\PaymentService;
use App\Domain\Finance\RefundService;
use App\Domain\Identity\Roles;
use App\Models\CommissionRule;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\CourseInstructor;
use App\Models\Enrollment;
use App\Models\ExamTest;
use App\Models\FinancialTransaction;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Organization;
use App\Models\PackageItem;
use App\Models\PaymentProof;
use App\Models\PaymentTransaction;
use App\Models\ProductPackage;
use App\Models\StudentSubscriptionPlan;
use App\Models\StudyMaterial;
use App\Models\SubscriptionPlan;
use App\Models\TestVersion;
use App\Models\User;
use App\Models\UserSubscription;
use App\Models\UserTestAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CommerceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        CommissionRule::create(['scope' => 'platform', 'platform_share_percent' => 30, 'is_active' => true]);
    }

    private function paidCourse(User $owner, float $price = 1000): Course
    {
        $course = Course::create(['title_en' => 'Paid Course', 'title_ne' => 'सशुल्क कोर्स',
            'slug' => 'paid-'.Str::random(8), 'description_en' => 'Desc', 'level' => 'all',
            'language_mode' => 'bilingual', 'access_type' => 'paid', 'price' => $price,
            'currency' => 'NPR', 'status' => 'published', 'published_at' => now(),
            'owner_type' => 'teacher', 'owner_user_id' => $owner->id, 'teacher_id' => $owner->id]);
        CourseInstructor::create(['course_id' => $course->id, 'user_id' => $owner->id,
            'instructor_role' => 'owner', 'revenue_share_percent' => 100, 'can_edit' => true,
            'can_manage_students' => true, 'can_grade' => true,
            'can_view_course_earnings' => true, 'status' => 'active']);
        return $course->fresh();
    }

    private function paidTest(User $owner, float $price = 500): ExamTest
    {
        $test = ExamTest::create(['slug' => 'paid-test-'.Str::random(8), 'title_en' => 'Paid Mock',
            'title_ne' => 'सशुल्क मक', 'created_by' => $owner->id, 'visibility' => 'platform',
            'test_type' => 'mock', 'status' => 'published', 'published_at' => now(),
            'duration_minutes' => 30, 'access_type' => 'paid', 'price' => $price, 'currency' => 'NPR']);
        $version = TestVersion::create(['exam_test_id' => $test->id, 'version_number' => 1,
            'snapshot' => ['duration_minutes' => 30, 'total_marks' => 0, 'items' => []],
            'content_hash' => hash('sha256', (string) $test->id), 'created_by' => $owner->id]);
        $test->update(['published_version_id' => $version->id, 'current_version' => 1]);
        return $test->fresh();
    }

    private function checkoutPaid(User $student, string $type, int $id, ?string $coupon = null): Order
    {
        app(CartService::class)->add($student, $type, $id);
        $order = app(CheckoutService::class)->checkout($student, $coupon, (string) Str::uuid());
        if ($order->status !== 'paid') {
            $order = app(PaymentService::class)->markPaid($order, 'manual', null,
                (float) $order->total, 'admin:test');
        }
        return $order->fresh();
    }

    public function test_cart_add_owned_blocked_and_coupon_math_limits_expiry(): void
    {
        $teacher = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $student = $this->makeUser(Roles::STUDENT);
        $course = $this->paidCourse($teacher, 1000);
        $test = $this->paidTest($teacher, 500);

        $cart = app(CartService::class);
        $cart->add($student, 'course', $course->id);
        $cart->add($student, 'exam_test', $test->id);

        Coupon::create(['code' => 'SAVE10', 'type' => 'percent', 'value' => 10,
            'max_discount' => 100, 'applies_to' => 'all', 'is_active' => true, 'per_user_limit' => 1]);
        $totals = $cart->totals($student, 'SAVE10');
        $this->assertSame(1500.0, $totals['subtotal']);
        $this->assertSame(100.0, $totals['discount']); // capped
        $this->assertSame(1400.0, $totals['total']);
        $this->assertSame(100.0, round(collect($totals['lines'])->sum('discount'), 2));

        Coupon::create(['code' => 'OLD', 'type' => 'fixed', 'value' => 50, 'applies_to' => 'all',
            'is_active' => true, 'expires_at' => now()->subDay()]);
        try {
            $cart->totals($student, 'OLD');
            $this->fail('Expired coupon accepted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('expired', $e->getMessage());
        }

        // Owned course cannot be re-added.
        Enrollment::create(['user_id' => $student->id, 'course_id' => $course->id,
            'status' => 'active', 'enrolled_at' => now(), 'source' => 'manual']);
        try {
            $cart->add($student, 'course', $course->id);
            $this->fail('Owned course re-added');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('already own', $e->getMessage());
        }
    }

    public function test_checkout_idempotency_double_submit_same_order(): void
    {
        $teacher = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $student = $this->makeUser(Roles::STUDENT);
        $course = $this->paidCourse($teacher);
        app(CartService::class)->add($student, 'course', $course->id);
        $key = (string) Str::uuid();
        $a = app(CheckoutService::class)->checkout($student, null, $key);
        $b = app(CheckoutService::class)->checkout($student, null, $key);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Order::count());
        $this->assertSame('pending_payment', $a->status);
        $this->assertDatabaseHas('payment_status_logs', ['order_id' => $a->id, 'to_status' => 'pending_payment']);
    }

    public function test_manual_proof_approve_fulfills_course_and_invoice_and_ledger(): void
    {
        Storage::fake('private');
        $teacher = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $student = $this->makeUser(Roles::STUDENT);
        $accountant = $this->makeUser(Roles::ACCOUNTANT);
        $course = $this->paidCourse($teacher, 1000);

        $this->actingAs($student)->post(route('student.cart.add'),
            ['type' => 'course', 'id' => $course->id])->assertRedirect(route('student.cart'));
        $this->actingAs($student)->post(route('student.checkout'),
            ['idempotency_key' => (string) Str::uuid(), 'method' => 'manual']);
        $order = Order::firstOrFail();
        $this->assertSame('pending_payment', $order->status);

        $this->actingAs($student)->post(route('student.orders.proof', $order->id), [
            'proof' => UploadedFile::fake()->image('proof.jpg'),
            'amount_claimed' => 1000, 'reference' => 'TXN123',
        ])->assertSessionHas('success');
        $this->assertSame('payment_submitted', $order->fresh()->status);
        $proof = PaymentProof::firstOrFail();

        // Another student cannot view the proof file.
        $other = $this->makeUser(Roles::STUDENT);
        $this->actingAs($other)->get(route('commerce.proof.file', $proof->id))->assertForbidden();

        $this->actingAs($accountant)->post(route('admin.finance.proofs.approve', $proof->id))
            ->assertSessionHas('success');
        $order->refresh();
        $this->assertSame('paid', $order->status);
        $this->assertDatabaseHas('enrollments', ['user_id' => $student->id,
            'course_id' => $course->id, 'status' => 'active']);
        $this->assertSame(1, Invoice::where('order_id', $order->id)->count());
        // Commission split reconciles: 300 platform + 700 teacher = 1000.
        $this->assertSame(300.0, (float) FinancialTransaction::where('order_id', $order->id)
            ->where('type', 'platform_commission')->sum('amount'));
        $this->assertSame(700.0, (float) FinancialTransaction::where('order_id', $order->id)
            ->where('type', 'teacher_earning')->where('beneficiary_user_id', $teacher->id)->sum('amount'));
        // Double approve / double mark-paid is idempotent.
        app(PaymentService::class)->markPaid($order, 'manual', null, 1000, 'admin:test');
        $this->assertSame(1, FinancialTransaction::where('order_id', $order->id)
            ->where('type', 'sale')->count());
    }

    public function test_proof_reject_allows_reupload_and_partial_amount_blocked(): void
    {
        Storage::fake('private');
        $teacher = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $student = $this->makeUser(Roles::STUDENT);
        $admin = $this->makeUser(Roles::ADMIN);
        $course = $this->paidCourse($teacher, 1000);
        app(CartService::class)->add($student, 'course', $course->id);
        $order = app(CheckoutService::class)->checkout($student, null, (string) Str::uuid());

        $this->actingAs($student)->post(route('student.orders.proof', $order->id), [
            'proof' => UploadedFile::fake()->image('p.jpg'), 'amount_claimed' => 500,
        ]);
        $proof = PaymentProof::firstOrFail();
        // Partial amount cannot be approved.
        $this->actingAs($admin)->post(route('admin.finance.proofs.approve', $proof->id))
            ->assertSessionHas('error');
        $this->assertSame('payment_submitted', $order->fresh()->status);
        $this->actingAs($admin)->post(route('admin.finance.proofs.reject', $proof->id),
            ['notes' => 'Amount mismatch'])->assertSessionHas('success');
        $this->assertSame('pending_payment', $order->fresh()->status);
        // Re-upload full amount works.
        $this->actingAs($student)->post(route('student.orders.proof', $order->id), [
            'proof' => UploadedFile::fake()->image('p2.jpg'), 'amount_claimed' => 1000,
        ])->assertSessionHas('success');
        $this->assertSame('payment_submitted', $order->fresh()->status);
    }

    public function test_package_and_material_and_subscription_fulfillment(): void
    {
        $teacher = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $student = $this->makeUser(Roles::STUDENT);
        $test = $this->paidTest($teacher, 500);
        $material = StudyMaterial::create(['title_en' => 'Notes', 'title_ne' => 'नोट',
            'access' => 'paid', 'status' => 'published', 'uploaded_by' => $teacher->id,
            'external_url' => 'https://example.com/notes.pdf']);
        $package = ProductPackage::create(['type' => 'test_package', 'title_en' => 'Bundle',
            'title_ne' => 'बन्डल', 'slug' => 'bundle-'.Str::random(6), 'price' => 499,
            'status' => 'published', 'created_by' => $teacher->id, 'validity_days' => 90]);
        PackageItem::create(['package_id' => $package->id, 'item_type' => 'exam_test', 'item_id' => $test->id]);
        PackageItem::create(['package_id' => $package->id, 'item_type' => 'study_material', 'item_id' => $material->id]);

        // Paid test locked before purchase.
        $this->actingAs($student)->post(route('student.tests.start', $test->id))->assertForbidden();

        $this->checkoutPaid($student, 'package', $package->id);
        $ent = app(EntitlementService::class);
        $this->assertTrue($ent->hasTestAccess($student, $test->fresh()));
        $this->assertTrue($ent->hasMaterialAccess($student, $material->fresh()));
        $this->actingAs($student)->get(route('student.materials.download', $material->id))
            ->assertRedirect('https://example.com/notes.pdf');

        // Student subscription all_tests unlocks another paid test.
        $plan = StudentSubscriptionPlan::create(['name_en' => 'All Tests', 'name_ne' => 'सबै परीक्षा',
            'slug' => 'all-tests-'.Str::random(6), 'price' => 999, 'duration_days' => 30,
            'features' => ['all_tests' => true], 'is_active' => true]);
        $other = $this->makeUser(Roles::STUDENT);
        $this->assertFalse($ent->hasTestAccess($other, $test->fresh()));
        $this->checkoutPaid($other, 'student_subscription', $plan->id);
        $this->assertTrue($ent->hasTestAccess($other, $test->fresh()));
    }

    public function test_institution_subscription_purchase_activates_org_plan(): void
    {
        $owner = $this->makeUser(Roles::INSTITUTION_OWNER, Roles::STUDENT);
        $org = Organization::create(['name' => 'Test Institute', 'slug' => 'test-inst-'.Str::random(6),
            'owner_user_id' => $owner->id, 'status' => 'active',
            'verification_status' => 'verified', 'is_public' => true]);
        app(\App\Domain\Institution\InstitutionService::class)->attachMember($org, $owner, 'owner');
        $plan = SubscriptionPlan::create(['name_en' => 'Starter', 'name_ne' => 'स्टार्टर',
            'slug' => 'starter-'.Str::random(6), 'price' => 9999, 'duration_days' => 365,
            'student_limit' => 200, 'teacher_limit' => 20, 'is_active' => true]);

        app(CartService::class)->add($owner, 'institution_subscription', $plan->id, $org->id);
        $order = app(CheckoutService::class)->checkout($owner, null, (string) Str::uuid());
        app(PaymentService::class)->markPaid($order, 'manual', null, (float) $order->total, 'admin:test');

        $this->assertDatabaseHas('organization_subscriptions', ['organization_id' => $org->id,
            'subscription_plan_id' => $plan->id, 'status' => 'active']);
        $this->assertDatabaseHas('institution_invoices', ['organization_id' => $org->id, 'status' => 'paid']);
    }

    public function test_esewa_signature_valid_forged_amount_mismatch_duplicate_callback(): void
    {
        config(['payments.esewa.product_code' => 'EPAYTEST', 'payments.esewa.secret' => 'test-secret',
            'payments.esewa.status_url' => 'https://esewa.example/status']);
        app(FinanceSettings::class)->setMany(['gateway_esewa_enabled' => '1']);
        $teacher = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $student = $this->makeUser(Roles::STUDENT);
        $course = $this->paidCourse($teacher, 1000);
        app(CartService::class)->add($student, 'course', $course->id);
        $order = app(CheckoutService::class)->checkout($student, null, (string) Str::uuid());

        $gateway = app(EsewaGateway::class);
        $init = $gateway->initiate($order);
        $uuid = $init['fields']['transaction_uuid'];

        Http::fake(['esewa.example/*' => Http::response(
            ['status' => 'COMPLETE', 'total_amount' => '1000.00'], 200)]);

        $payload = ['transaction_code' => 'TXN1', 'status' => 'COMPLETE',
            'total_amount' => '1000.00', 'transaction_uuid' => $uuid,
            'product_code' => 'EPAYTEST',
            'signed_field_names' => 'transaction_code,status,total_amount,transaction_uuid,product_code'];
        $message = 'transaction_code=TXN1,status=COMPLETE,total_amount=1000.00,transaction_uuid='.$uuid.',product_code=EPAYTEST';
        $payload['signature'] = $gateway->sign($message);
        $data = base64_encode(json_encode($payload));

        // Forged signature does not pay.
        $forged = $payload; $forged['signature'] = 'forged';
        $this->get(route('commerce.gateway.callback', 'esewa').'?data='.base64_encode(json_encode($forged)))
            ->assertRedirect(route('student.orders'));
        $this->assertSame('pending_payment', $order->fresh()->status);

        // Frontend success alone (no data) does not pay.
        $this->get(route('commerce.gateway.callback', 'esewa').'?status=COMPLETE')
            ->assertRedirect(route('student.orders'));
        $this->assertSame('pending_payment', $order->fresh()->status);

        // Valid callback pays exactly once; duplicate is idempotent.
        $this->get(route('commerce.gateway.callback', 'esewa').'?data='.$data)
            ->assertRedirect(route('student.orders.show', $order->id));
        $this->assertSame('paid', $order->fresh()->status);
        $this->get(route('commerce.gateway.callback', 'esewa').'?data='.$data);
        $this->assertSame(1, FinancialTransaction::where('order_id', $order->id)->where('type', 'sale')->count());
        $this->assertSame(1, Enrollment::where('user_id', $student->id)->where('course_id', $course->id)->count());
    }

    public function test_khalti_lookup_mock_and_amount_mismatch(): void
    {
        config(['payments.khalti.secret' => 'khalti-secret',
            'payments.khalti.initiate_url' => 'https://khalti.example/initiate',
            'payments.khalti.lookup_url' => 'https://khalti.example/lookup']);
        app(FinanceSettings::class)->setMany(['gateway_khalti_enabled' => '1']);
        $teacher = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $student = $this->makeUser(Roles::STUDENT);
        $course = $this->paidCourse($teacher, 1000);
        app(CartService::class)->add($student, 'course', $course->id);
        $order = app(CheckoutService::class)->checkout($student, null, (string) Str::uuid());

        Http::fake([
            'khalti.example/initiate' => Http::response(
                ['pidx' => 'pidx-1', 'payment_url' => 'https://khalti.example/pay'], 200),
            'khalti.example/lookup' => Http::response(
                ['status' => 'Completed', 'total_amount' => 50000], 200), // NPR 500 ≠ 1000
        ]);
        $this->actingAs($student)->post(route('student.orders.pay', [$order->id, 'khalti']))
            ->assertRedirect('https://khalti.example/pay');
        $this->get(route('commerce.gateway.callback', 'khalti').'?pidx=pidx-1&status=Completed')
            ->assertRedirect(route('student.orders'));
        $this->assertSame('pending_payment', $order->fresh()->status);
    }

    public function test_refund_full_and_partial_revokes_and_reverses(): void
    {
        $teacher = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $student = $this->makeUser(Roles::STUDENT);
        $admin = $this->makeUser(Roles::ADMIN);
        $course = $this->paidCourse($teacher, 1000);
        $test = $this->paidTest($teacher, 500);
        $cart = app(CartService::class);
        $cart->add($student, 'course', $course->id);
        $cart->add($student, 'exam_test', $test->id);
        $order = app(CheckoutService::class)->checkout($student, null, (string) Str::uuid());
        app(PaymentService::class)->markPaid($order, 'manual', null, 1500, 'admin:test');
        $this->assertDatabaseHas('enrollments', ['user_id' => $student->id, 'status' => 'active']);
        $this->assertTrue(app(EntitlementService::class)->hasTestAccess($student, $test->fresh()));

        // Partial refund of the test item only.
        $testItem = $order->items()->where('item_type', 'exam_test')->first();
        $refund = app(RefundService::class)->request($student, $order->fresh(), $testItem->id, 'Not needed');
        app(RefundService::class)->process($refund, $admin);
        $this->assertSame('partially_refunded', $order->fresh()->status);
        $this->assertFalse(app(EntitlementService::class)->hasTestAccess($student, $test->fresh()));
        $this->assertDatabaseHas('enrollments', ['user_id' => $student->id, 'status' => 'active']);
        // Teacher earning for test reversed (500*70%=350).
        $this->assertSame(-350.0, (float) FinancialTransaction::where('order_id', $order->id)
            ->where('type', 'refund')->where('beneficiary_user_id', $teacher->id)->sum('amount'));

        // Full remaining refund.
        $refund2 = app(RefundService::class)->request($student, $order->fresh(), null, 'Changed mind');
        app(RefundService::class)->process($refund2, $admin);
        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertDatabaseHas('enrollments', ['user_id' => $student->id, 'status' => 'cancelled']);
        $this->assertSame('refunded', Invoice::where('order_id', $order->id)->value('status'));
        // Idempotent re-process.
        app(RefundService::class)->process($refund2->fresh(), $admin);
        $this->assertSame(2, FinancialTransaction::where('order_id', $order->id)
            ->where('type', 'refund')->where('beneficiary_user_id', $teacher->id)->count());
    }

    public function test_subscription_renewal_extends_and_reminders_expire(): void
    {
        $student = $this->makeUser(Roles::STUDENT);
        $plan = StudentSubscriptionPlan::create(['name_en' => 'Pro', 'name_ne' => 'प्रो',
            'slug' => 'pro-'.Str::random(6), 'price' => 999, 'duration_days' => 30,
            'features' => ['all_tests' => true], 'is_active' => true]);
        $this->checkoutPaid($student, 'student_subscription', $plan->id);
        $sub = UserSubscription::where('user_id', $student->id)->firstOrFail();
        $firstEnd = $sub->ends_at->copy();
        $this->checkoutPaid($student, 'student_subscription', $plan->id);
        $sub->refresh();
        $this->assertSame(1, UserSubscription::where('user_id', $student->id)->count());
        $this->assertTrue($sub->ends_at->equalTo($firstEnd->copy()->addDays(30)));

        $sub->update(['ends_at' => now()->subDay()]);
        $this->artisan('finance:subscription-reminders')->assertExitCode(0);
        $this->assertSame('expired', $sub->fresh()->status);
    }

    public function test_teacher_earnings_isolation_and_finance_settings_central_only(): void
    {
        $teacherA = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $teacherB = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $student = $this->makeUser(Roles::STUDENT);
        $course = $this->paidCourse($teacherA, 1000);
        $this->checkoutPaid($student, 'course', $course->id);

        $this->actingAs($teacherB)->get(route('teacher.earnings.index'))
            ->assertOk()->assertInertia(fn ($page) => $page
                ->where('balances.lifetime_earnings', 0)->where('sales', []));
        $this->actingAs($teacherA)->get(route('teacher.earnings.index'))
            ->assertOk()->assertInertia(fn ($page) => $page->has('sales', 1));

        // Settings: accountant/student/teacher denied, admin allowed.
        $accountant = $this->makeUser(Roles::ACCOUNTANT);
        $this->actingAs($accountant)->get(route('admin.finance.settings'))->assertForbidden();
        $this->actingAs($student)->get(route('admin.finance.settings'))->assertForbidden();
        $admin = $this->makeUser(Roles::ADMIN);
        $this->actingAs($admin)->patch(route('admin.finance.settings.update'),
            ['bank_name' => 'Test Bank', 'account_number' => '12345', 'tax_percent' => 0])
            ->assertSessionHas('success');
        $this->assertSame('Test Bank', app(FinanceSettings::class)->get('bank_name'));
        // Accountant can verify + reports.
        $this->actingAs($accountant)->get(route('admin.finance.proofs'))->assertOk();
        $this->actingAs($accountant)->get(route('admin.finance.reports'))->assertOk();
    }

    public function test_reports_numbers_and_invoice_owner_only_and_guest_redirects(): void
    {
        $teacher = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $student = $this->makeUser(Roles::STUDENT);
        $course = $this->paidCourse($teacher, 1000);
        Coupon::create(['code' => 'TEN', 'type' => 'percent', 'value' => 10,
            'applies_to' => 'all', 'is_active' => true]);
        $order = $this->checkoutPaid($student, 'course', $course->id, 'TEN');
        $this->assertSame(900.0, (float) $order->total);

        $admin = $this->makeUser(Roles::ADMIN);
        $this->actingAs($admin)->get(route('admin.finance.reports'))
            ->assertOk()->assertInertia(fn ($page) => $page
                ->where('byType.0.revenue', 900)
                ->where('byCoupon.0.code', 'TEN'));
        $this->actingAs($admin)->get(route('admin.finance.ledger', ['export' => 1]))
            ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $invoice = Invoice::where('order_id', $order->id)->firstOrFail();
        $this->actingAs($student)->get(route('student.invoices.show', $invoice->id))->assertOk();
        $other = $this->makeUser(Roles::STUDENT);
        $this->actingAs($other)->get(route('student.invoices.show', $invoice->id))->assertForbidden();

        auth()->logout();
        $this->get(route('student.cart'))->assertRedirect(route('login'));
        $this->get(route('packages.index'))->assertOk();
    }

    public function test_free_order_fulfills_immediately_and_gateway_disabled_honest(): void
    {
        $teacher = $this->makeUser(Roles::EXTERNAL_TEACHER);
        $student = $this->makeUser(Roles::STUDENT);
        $package = ProductPackage::create(['type' => 'course_package', 'title_en' => 'Free Bundle',
            'title_ne' => 'निःशुल्क', 'slug' => 'free-'.Str::random(6), 'price' => 0,
            'status' => 'published', 'created_by' => $teacher->id]);
        $course = $this->paidCourse($teacher, 1000);
        PackageItem::create(['package_id' => $package->id, 'item_type' => 'course', 'item_id' => $course->id]);
        $order = $this->checkoutPaid($student, 'package', $package->id);
        $this->assertSame('paid', $order->status);
        $this->assertDatabaseHas('enrollments', ['user_id' => $student->id,
            'course_id' => $course->id, 'status' => 'active']);

        // Gateway not configured: initiate refuses honestly.
        $course2 = $this->paidCourse($teacher, 500);
        $student2 = $this->makeUser(Roles::STUDENT);
        app(CartService::class)->add($student2, 'course', $course2->id);
        $order2 = app(CheckoutService::class)->checkout($student2, null, (string) Str::uuid());
        $this->actingAs($student2)->post(route('student.orders.pay', [$order2->id, 'esewa']))
            ->assertSessionHas('error');
        $this->assertSame('pending_payment', $order2->fresh()->status);
    }
}
