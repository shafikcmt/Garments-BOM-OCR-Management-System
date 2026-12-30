<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One instance per request, so every PO / PRA change in that request
        // shares a single recalculation per workspace file.
        $this->app->singleton(\App\Services\SupplyChainWorkspaceSync::class);

        // Every PDF is drawn through this one service: enough memory and time
        // for a long document, and a very long one drawn in parts.
        $this->app->extend('dompdf.wrapper', fn ($pdf, $app) => new \App\Support\LongPdf($app['dompdf'], $app['config'], $app['files'], $app['view']));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \App\Services\SupplyChainWorkspaceSync::observe();

        // SMTP details saved on the Admin screen (Settings, Mail) override the server's mail setting.
        \App\Support\MailSettings::apply();

        // $timestamp->local(): the same instant on the Dhaka clock, for display.
        \Illuminate\Support\Carbon::macro('local', fn () => \App\Support\LocalTime::of($this));

        // One date style everywhere: 01-JAN-2026 (day-MONTH-year).
        foreach ([\Carbon\Carbon::class, \Carbon\CarbonImmutable::class] as $carbon) {
            $carbon::macro('dmy', fn () => strtoupper($this->format('d-M-Y')));
            $carbon::macro('dmyTime', fn () => strtoupper($this->format('d-M-Y, h:i A')));
            $carbon::macro('dmyTime24', fn () => strtoupper($this->format('d-M-Y H:i')));
        }

        /*
         * Pagination is drawn in this application's own language.
         *
         * Laravel's default is `pagination::tailwind`, and it was never
         * overridden — so every `{{ $rows->links() }}` in a Bootstrap-5 UI
         * emitted a Tailwind paginator. It worked, because tailwind.config.js
         * scans the vendor pagination views, but it looked like nothing else in
         * the app and its `justify-between` left a hand's width of empty space
         * between the record count and the page buttons on a wide screen.
         *
         * Set here rather than per screen, so all seventeen paginated screens
         * agree without any of them carrying pagination markup of its own.
         */
        /*
         * Deliberately resources/views/pagination, not the conventional
         * resources/views/vendor/pagination: .gitignore carries a bare
         * `vendor/`, which git matches at any depth, so a view published to the
         * conventional path is ignored and would never reach the server.
         */
        Paginator::defaultView('pagination.gx');

        /*
         * The admin role passes every permission check.
         *
         * Until now admin could only do what it had been granted one permission
         * at a time — all 41 of them, listed out. That works only for as long as
         * nobody adds a 42nd: the moment a new `can:` check appears anywhere,
         * admin fails it until someone remembers to grant it, and the account
         * that is supposed to fix the problem is the one locked out of it.
         *
         * Returning true short-circuits the check; returning NULL (not false)
         * lets everyone else fall through to the normal role and permission
         * lookup, so this grants admin more and takes nothing from anyone.
         *
         * Deliberately keyed on the role rather than a column on users, so
         * there is exactly one place that decides who is a super user and it is
         * the same place the rest of the app already looks.
         */
        Gate::before(function (User $user) {
            return $user->hasRole('admin') ? true : null;
        });

        // Production Reports: may this person upload at least one Excel type?
        // Either the all-types "Upload Excel" right or an entry right for one
        // type (see ProductionReportUpload::allowedTypes). Not a stored
        // permission, so it never shows in the matrix.
        Gate::define('production_reports.upload.any', fn (User $user) => \App\Models\ProductionReportUpload::allowedTypes($user) !== []);
    }
}
