<?php
// bootstrap/app.php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureOnboardingComplete;
use App\Http\Middleware\EnsureOnboardingStep;
use App\Http\Middleware\PreventBackButtonCache;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \App\Http\Middleware\ExpireStaleReservations::class,
            \App\Http\Middleware\EnforceSessionTimeout::class,
        ]);

        // Register middleware aliases
        $middleware->alias([
            'admin'              => EnsureUserIsAdmin::class,
            'onboarding.complete'=> EnsureOnboardingComplete::class,
            'onboarding.step'    => EnsureOnboardingStep::class,
            'prevent.back.cache' => PreventBackButtonCache::class,
            'balance.settled'    => \App\Http\Middleware\EnsureBalanceSettled::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule) {
        // Removed billing:flag-overdue
        // Every 5 minutes so a stay ends at its actual check-out time
        $schedule->command('reservations:expire-past')->everyFiveMinutes()->withoutOverlapping();

        // Tenants with no reservation for 6 months → Inactive + one email
        $schedule->command('tenants:mark-inactive')->dailyAt('08:00')->withoutOverlapping();

        // Temporary uploads from sign-ups that were never finished (no account exists for them)
        $schedule->command('signup:purge-pending')->hourly()->withoutOverlapping();

        // Remaining-balance SMS reminders / payment-policy cancellations
        $schedule->command('billing:balance-reminders')->everyMinute()->withoutOverlapping();

        // Heartbeat: proves the server's cron is calling `schedule:run`.
        // Settings → Data Management warns when it stops (e.g. no cron job
        // on the hosting), because then automatic backups never run.
        $schedule->call(fn () => \App\Services\DatabaseBackup::beat())
            ->everyMinute()->name('scheduler-heartbeat');

        // Automatic database backups: on/off, frequency and retention are set in
        // Admin → Settings → Data Management (re-read on every scheduler tick)
        // Checked every minute; the command only backs up when one is due
        // (DatabaseBackup::autoDue), so a cron minute skipped by the host
        // doesn't lose the backup.
        $schedule->command('backup:database --auto --if-due')
            ->everyMinute()->withoutOverlapping(60);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();