<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Homepage redesign: course compare-at price, previous-year test flag,
   mobile-app waitlist capture. Additive only. */
return new class extends Migration {
    public function up(): void {
        if (!Schema::hasColumn('courses','compare_at_price')) {
            Schema::table('courses', fn(Blueprint $t)=>$t->decimal('compare_at_price',10,2)->nullable()->after('price'));
        }
        if (!Schema::hasColumn('exam_tests','is_previous_year')) {
            Schema::table('exam_tests', fn(Blueprint $t)=>$t->boolean('is_previous_year')->default(false)->index()->after('test_type'));
        }
        if (!Schema::hasTable('app_waitlist')) {
            Schema::create('app_waitlist', function (Blueprint $t) {
                $t->id();
                $t->string('email')->unique();
                $t->string('source')->default('homepage');
                $t->timestamps();
            });
        }
    }
    public function down(): void {
        Schema::dropIfExists('app_waitlist');
        if (Schema::hasColumn('exam_tests','is_previous_year')) {
            Schema::table('exam_tests', fn(Blueprint $t)=>$t->dropColumn('is_previous_year'));
        }
        if (Schema::hasColumn('courses','compare_at_price')) {
            Schema::table('courses', fn(Blueprint $t)=>$t->dropColumn('compare_at_price'));
        }
    }
};
