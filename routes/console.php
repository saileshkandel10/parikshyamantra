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
