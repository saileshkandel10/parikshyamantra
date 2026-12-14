<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/** Phase 10 — Content Management & Communication. */
return new class extends Migration {
    private function workflow(Blueprint $t): void {
        $t->string('status',30)->default('draft')->index();
        $t->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
        $t->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
        $t->text('review_comment')->nullable();
        $t->timestamp('publish_at')->nullable()->index();
        $t->timestamp('expires_at')->nullable()->index();
        $t->timestamp('published_at')->nullable();
    }
    private function seo(Blueprint $t): void {
        $t->string('meta_title_en')->nullable(); $t->string('meta_title_ne')->nullable();
        $t->text('meta_description_en')->nullable(); $t->text('meta_description_ne')->nullable();
        $t->string('og_image',1024)->nullable(); $t->string('canonical_url',1024)->nullable();
        $t->string('robots',60)->default('index,follow');
    }
    public function up(): void {
        Schema::create('content_revisions', function (Blueprint $t) {
            $t->id(); $t->string('content_type',60)->index(); $t->unsignedBigInteger('content_id')->index();
            $t->string('action',40); $t->string('status_from',30)->nullable(); $t->string('status_to',30)->nullable();
            $t->json('snapshot')->nullable(); $t->text('comment')->nullable();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete(); $t->timestamps();
            $t->index(['content_type','content_id']);
        });
        Schema::create('cms_pages', function (Blueprint $t) {
            $t->id(); $t->string('slug')->unique();
            $t->string('title_en'); $t->string('title_ne')->nullable();
            $t->longText('body_en')->nullable(); $t->longText('body_ne')->nullable();
            $t->string('template',40)->default('default'); $t->boolean('show_in_footer')->default(false);
            $t->unsignedInteger('sort_order')->default(0);
            $this->seo($t); $this->workflow($t); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('navigation_menus', function (Blueprint $t) {
            $t->id(); $t->string('location',30)->unique(); $t->string('name'); $t->timestamps();
        });
        Schema::create('navigation_menu_items', function (Blueprint $t) {
            $t->id(); $t->foreignId('navigation_menu_id')->constrained()->cascadeOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('navigation_menu_items')->nullOnDelete();
            $t->string('label_en'); $t->string('label_ne')->nullable();
            $t->string('url',1024)->nullable();
            $t->foreignId('page_id')->nullable()->constrained('cms_pages')->nullOnDelete();
            $t->string('icon',60)->nullable(); $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true); $t->string('target',10)->default('_self');
            $t->string('visibility',10)->default('all'); $t->timestamps();
        });
        Schema::create('homepage_banners', function (Blueprint $t) {
            $t->id(); $t->string('title_en'); $t->string('title_ne')->nullable();
            $t->text('subtitle_en')->nullable(); $t->text('subtitle_ne')->nullable();
            $t->string('image_path')->nullable(); $t->string('image_alt')->nullable();
            $t->string('link_url',1024)->nullable(); $t->string('button_label_en')->nullable(); $t->string('button_label_ne')->nullable();
            $t->unsignedInteger('sort_order')->default(0); $t->boolean('is_active')->default(true);
            $t->timestamp('starts_at')->nullable(); $t->timestamp('ends_at')->nullable();
            $t->string('status',20)->default('draft')->index();
            $t->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps(); $t->softDeletes();
        });
        Schema::create('article_categories', function (Blueprint $t) {
            $t->id(); $t->string('name_en'); $t->string('name_ne')->nullable(); $t->string('slug')->unique();
            $t->text('description_en')->nullable(); $t->text('description_ne')->nullable();
            $t->unsignedInteger('sort_order')->default(0); $t->boolean('is_active')->default(true);
            $t->timestamps(); $t->softDeletes();
        });
        Schema::create('articles', function (Blueprint $t) {
            $t->id(); $t->string('type',30)->default('blog')->index(); $t->string('slug')->unique();
            $t->string('title_en'); $t->string('title_ne')->nullable();
            $t->text('excerpt_en')->nullable(); $t->text('excerpt_ne')->nullable();
            $t->longText('body_en')->nullable(); $t->longText('body_ne')->nullable();
            $t->string('cover_image')->nullable(); $t->string('cover_alt')->nullable();
            $t->foreignId('article_category_id')->nullable()->constrained()->nullOnDelete();
            $t->json('tags')->nullable();
            $t->foreignId('examination_category_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('examination_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('is_featured')->default(false); $t->unsignedBigInteger('views')->default(0);
            $t->date('affairs_date')->nullable()->index();
            $this->seo($t); $this->workflow($t); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('notices', function (Blueprint $t) {
            $t->id(); $t->string('slug')->unique();
            $t->string('title_en'); $t->string('title_ne')->nullable();
            $t->longText('body_en')->nullable(); $t->longText('body_ne')->nullable();
            $t->string('type',30)->default('notice')->index();
            $t->string('audience',30)->default('all')->index();
            $t->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('examination_category_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('examination_id')->nullable()->constrained()->nullOnDelete();
            $t->string('attachment_path')->nullable(); $t->string('attachment_name')->nullable();
            $t->boolean('is_pinned')->default(false); $t->boolean('notify_on_publish')->default(true);
            $this->seo($t); $this->workflow($t); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('resource_categories', function (Blueprint $t) {
            $t->id(); $t->foreignId('parent_id')->nullable()->constrained('resource_categories')->nullOnDelete();
            $t->string('name_en'); $t->string('name_ne')->nullable(); $t->string('slug')->unique();
            $t->text('description_en')->nullable(); $t->text('description_ne')->nullable();
            $t->unsignedInteger('sort_order')->default(0); $t->boolean('is_active')->default(true);
            $t->timestamps(); $t->softDeletes();
        });
        Schema::table('study_materials', function (Blueprint $t) {
            $t->unsignedBigInteger('resource_category_id')->nullable()->index();
            $t->string('slug')->nullable()->unique();
            $t->string('access_level',20)->nullable()->index();
            $t->decimal('price',12,2)->nullable(); $t->string('language',20)->default('bilingual');
            $t->unsignedBigInteger('file_size')->nullable(); $t->string('mime_type',120)->nullable();
            $t->unsignedInteger('pages')->nullable();
            $t->string('meta_title_en')->nullable(); $t->string('meta_title_ne')->nullable();
            $t->text('meta_description_en')->nullable(); $t->text('meta_description_ne')->nullable();
            $t->string('og_image',1024)->nullable(); $t->string('canonical_url',1024)->nullable();
            $t->string('robots',60)->default('index,follow');
            $t->unsignedBigInteger('reviewer_id')->nullable();
            $t->text('review_comment')->nullable();
            $t->timestamp('publish_at')->nullable(); $t->timestamp('expires_at')->nullable();
            $t->timestamp('published_at')->nullable();
        });
        // Backfill access_level/slug from legacy access (free|enrolled|paid).
        foreach (DB::table('study_materials')->get(['id','access','title_en']) as $m) {
            DB::table('study_materials')->where('id',$m->id)->update([
                'access_level'=>$m->access ?: 'free',
                'slug'=>\Illuminate\Support\Str::slug($m->title_en).'-'.$m->id,
            ]);
        }
        foreach (['courses','exam_tests','product_packages'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('meta_title_en')->nullable(); $t->string('meta_title_ne')->nullable();
                $t->text('meta_description_en')->nullable(); $t->text('meta_description_ne')->nullable();
                $t->string('og_image',1024)->nullable(); $t->string('canonical_url',1024)->nullable();
                $t->string('robots',60)->default('index,follow');
            });
        }
        Schema::create('content_redirects', function (Blueprint $t) {
            $t->id(); $t->string('content_type',40); $t->string('old_slug'); $t->string('new_slug');
            $t->timestamps(); $t->unique(['content_type','old_slug']);
        });
        Schema::create('email_logs', function (Blueprint $t) {
            $t->id(); $t->string('to_address'); $t->string('subject')->nullable();
            $t->string('template',80)->nullable()->index(); $t->string('status',20)->index();
            $t->text('error')->nullable(); $t->timestamps();
        });
        Schema::create('sms_logs', function (Blueprint $t) {
            $t->id(); $t->string('to_masked'); $t->string('provider',30)->index();
            $t->string('status',20)->index(); $t->text('response')->nullable(); $t->timestamps();
        });
        Schema::create('notification_preferences', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('category',30); $t->boolean('in_app')->default(true);
            $t->boolean('email')->default(true); $t->boolean('sms')->default(false);
            $t->timestamps(); $t->unique(['user_id','category']);
        });
        Schema::create('notification_broadcasts', function (Blueprint $t) {
            $t->id(); $t->string('segment_type',20); $t->string('segment_value')->nullable();
            $t->string('category',30)->default('system'); $t->string('title'); $t->text('message');
            $t->string('url',1024)->nullable(); $t->json('channels')->nullable();
            $t->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('recipients_count')->default(0); $t->string('status',20)->default('queued');
            $t->timestamps();
        });
    }
    public function down(): void {
        foreach (['notification_broadcasts','notification_preferences','sms_logs','email_logs','content_redirects',
            'resource_categories','notices','articles','article_categories','homepage_banners',
            'navigation_menu_items','navigation_menus','cms_pages','content_revisions'] as $x) Schema::dropIfExists($x);
        Schema::table('study_materials', function (Blueprint $t) {
            $t->dropColumn(['resource_category_id','slug','access_level','price','language','file_size','mime_type','pages',
                'meta_title_en','meta_title_ne','meta_description_en','meta_description_ne','og_image','canonical_url','robots',
                'reviewer_id','review_comment','publish_at','expires_at','published_at']);
        });
        foreach (['courses','exam_tests','product_packages'] as $table) {
            Schema::table($table, fn(Blueprint $t)=>$t->dropColumn(['meta_title_en','meta_title_ne','meta_description_en','meta_description_ne','og_image','canonical_url','robots']));
        }
    }
};
