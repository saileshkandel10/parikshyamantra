<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use App\Domain\Examination\AttemptService;
use App\Models\ExamAttempt;
use Illuminate\Support\Facades\Schedule;
Artisan::command('exams:expire-attempts', function (AttemptService $service) {
    $count=0;
    ExamAttempt::where('status','in_progress')->where('expires_at','<',now())->chunkById(100,function($attempts) use ($service,&$count){
        foreach($attempts as $a){ $service->expireIfNeeded($a); $count++; }
    });
    $this->info("Expired {$count} attempt(s).");
})->purpose('Auto-submit expired exam attempts');
Schedule::command('exams:expire-attempts')->everyMinute();

use App\Models\OrganizationSubscription;
use App\Models\UserSubscription;
use App\Notifications\MarketplaceNotification;
Artisan::command('finance:subscription-reminders', function () {
    $sent = 0;
    // Expire finished subscriptions.
    $expired = UserSubscription::where('status','active')->where('ends_at','<=',now())->get();
    foreach ($expired as $sub) {
        $sub->update(['status'=>'expired']);
        if ($sub->user) app(\App\Domain\Communication\NotificationDispatcher::class)->send($sub->user,'subscription',null,
            \App\Mail\BrandedMail::subscriptionExpiry($sub->user->name,$sub->plan?->name_en ?? 'student','has expired'));
        $sub->user?->notify(new MarketplaceNotification('Subscription expired',
            'Your subscription has expired. Renew to restore all-access benefits.', '/student/subscriptions'));
        $sent++;
    }
    OrganizationSubscription::whereIn('status',['trial','active'])
        ->whereNotNull('ends_at')->where('ends_at','<=',now())
        ->update(['status'=>'expired']);
    // 7/3/1-day reminders (once per run day; scheduled daily).
    foreach ([7,3,1] as $days) {
        $subs = UserSubscription::with(['user','plan'])->where('status','active')
            ->whereBetween('ends_at',[now()->addDays($days)->startOfDay(),now()->addDays($days)->endOfDay()])
            ->get();
        foreach ($subs as $sub) {
            $sub->user?->notify(new MarketplaceNotification('Subscription ending soon',
                "Your {$sub->plan?->name_en} subscription ends in {$days} day(s). Renew to keep access.",
                '/student/subscriptions'));
            $sent++;
        }
        $orgSubs = OrganizationSubscription::with(['organization.owner','plan'])
            ->whereIn('status',['trial','active'])
            ->whereBetween('ends_at',[now()->addDays($days)->startOfDay(),now()->addDays($days)->endOfDay()])
            ->get();
        foreach ($orgSubs as $sub) {
            $sub->organization?->owner?->notify(new MarketplaceNotification('Institution subscription ending soon',
                "Your institution subscription ends in {$days} day(s). Renew from Subscriptions.",
                '/student/subscriptions'));
            $sent++;
        }
    }
    $this->info("Subscription reminders sent: {$sent}");
})->purpose('Expire subscriptions and send 7/3/1-day renewal reminders');
Schedule::command('finance:subscription-reminders')->dailyAt('08:00');


use App\Domain\Content\ContentWorkflowService;
use App\Models\Article;
use App\Models\Notice;
use App\Models\CmsPage;
use App\Models\StudyMaterial;
use App\Models\User;
Artisan::command('content:publish-scheduled', function (ContentWorkflowService $wf) {
    $count = 0;
    // System actor: first Super Admin (publish bypasses self-approve).
    $actor = User::role('Super Admin')->first();
    foreach ([Notice::class, Article::class, CmsPage::class, StudyMaterial::class] as $model) {
        $due = $model::where('status','approved')->whereNotNull('publish_at')
            ->where('publish_at','<=',now())
            ->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()))->get();
        foreach ($due as $item) {
            if ($actor) {
                $wf->transition($actor, $item, 'publish', 'Scheduled publishing', notify: true);
            } else {
                $item->update(['status'=>'published','published_at'=>now()]);
            }
            $count++;
        }
    }
    $this->info("Published {$count} scheduled item(s).");
})->purpose('Publish approved content whose publish_at is due');
Schedule::command('content:publish-scheduled')->hourly();

use App\Models\StudyPlan;
Artisan::command('planner:daily-reminders', function () {
    $sent = 0;
    $today = now('Asia/Kathmandu')->toDateString();
    StudyPlan::where('status', 'active')->with(['user', 'tasks' => fn ($q) => $q
        ->whereDate('scheduled_on', $today)->where('status', 'pending')])
        ->chunkById(100, function ($plans) use (&$sent) {
            foreach ($plans as $plan) {
                if ($plan->tasks->isEmpty() || !$plan->user) continue;
                $titles = $plan->tasks->pluck('title')->implode('; ');
                $plan->user->notify(new MarketplaceNotification('Today\'s study plan',
                    $titles, '/student/planner'));
                $sent++;
            }
        });
    $this->info("Study plan reminders sent: {$sent}");
})->purpose('Notify students of today\'s study plan tasks');
Schedule::command('planner:daily-reminders')->dailyAt('07:00');
