<?php

namespace App\Http\Middleware;

use App\Domain\Identity\DemoAccounts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensures env-gated demo accounts exist (no-op unless
 * DEMO_ACCOUNTS_ENABLED=true + DEMO_ACCOUNT_PASSWORD set).
 * On Vercel this runs on the first request of each fresh instance,
 * after api/index.php has seeded the ephemeral DB + Super Admin.
 */
class EnsureDemoAccounts
{
    public function handle(Request $request, Closure $next): Response
    {
        if (DemoAccounts::enabled()) {
            try {
                app(DemoAccounts::class)->ensure();
            } catch (\Throwable $e) {
                error_log('[pm-demo] '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine());
            }
        }

        return $next($request);
    }
}
