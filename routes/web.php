<?php

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Each audience area has its own route file with its own name prefix
| (public.*, admin.*, student.*, teacher.*, institution.*), plus
| auth.php for authentication/profile/applications.
| API routes live in routes/api.php.
|
*/

require __DIR__.'/public.php';
require __DIR__.'/auth.php';
require __DIR__.'/admin.php';
require __DIR__.'/student.php';
require __DIR__.'/teacher.php';
require __DIR__.'/institution.php';
require __DIR__.'/questions.php';
require __DIR__.'/tests.php';
require __DIR__.'/portal.php';
require __DIR__.'/marketplace.php';
require __DIR__.'/commerce.php';
require __DIR__.'/content.php';
require __DIR__.'/analytics_ai.php';
