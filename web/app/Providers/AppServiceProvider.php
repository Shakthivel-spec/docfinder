<?php

namespace App\Providers;

use App\Events\AppointmentBooked;
use App\Events\AppointmentCancelled;
use App\Events\AppointmentRescheduled;
use App\Events\AppointmentStatusChanged;
use App\Listeners\SendAppointmentNotifications;
use App\Listeners\LogNotificationDelivery;
use App\Models\Appointment;
use App\Models\ConsultationNote;
use App\Policies\AppointmentPolicy;
use App\Policies\ConsultationNotePolicy;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsService::class);
    }

    public function boot(): void
    {
        // Immutable dates everywhere: model casts and now() can never be mutated by accident.
        Date::use(CarbonImmutable::class);

        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        Gate::policy(Appointment::class, AppointmentPolicy::class);
        Gate::policy(ConsultationNote::class, ConsultationNotePolicy::class);

        // Notification fan-out (in-app, e-mail, push) can be slow (SMTP, FCM). On the sync queue it must not run inside the
        // HTTP request that triggered it (a slow push once made a SUCCESSFUL payment verification time out in the app), so
        // these listeners run after the response is sent. See App\Support\AfterResponse.
        foreach ([
            [AppointmentBooked::class, SendAppointmentNotifications::class, 'booked'],
            [AppointmentCancelled::class, SendAppointmentNotifications::class, 'cancelled'],
            [AppointmentRescheduled::class, SendAppointmentNotifications::class, 'rescheduled'],
            [AppointmentStatusChanged::class, SendAppointmentNotifications::class, 'statusChanged'],
            [\App\Events\AppointmentTimeChanged::class, SendAppointmentNotifications::class, 'timeChanged'],
            [\App\Events\PaymentOutcome::class, \App\Listeners\SendPaymentNotifications::class, 'notifyOutcome'],
            [\App\Events\CallEnded::class, \App\Listeners\SendCallNotifications::class, 'ended'],
            [\App\Events\CallParticipantJoined::class, \App\Listeners\SendCallNotifications::class, 'joined'],
        ] as [$event, $listener, $method]) {
            Event::listen($event, fn ($e) => \App\Support\AfterResponse::run(fn () => app($listener)->{$method}($e)));
        }

        Event::listen(NotificationSent::class, [LogNotificationDelivery::class, 'sent']);
        Event::listen(NotificationFailed::class, [LogNotificationDelivery::class, 'failed']);

        Event::listen(Login::class, function (Login $event) {
            $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
        });

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        // Credential endpoints: keyed by email + IP so one attacker cannot lock out everyone.
        RateLimiter::for('auth', fn (Request $request) => [
            Limit::perMinute(10)->by($request->ip()),
            Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()),
        ]);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        // Public website booking: separate named limiters (unnamed ones nested on a route would share one counter).
        RateLimiter::for('booking-pages', fn (Request $request) => Limit::perMinute(60)->by('bp|'.$request->ip()));
        RateLimiter::for('booking-code', fn (Request $request) => Limit::perMinute(10)->by('bc|'.$request->ip()));
        RateLimiter::for('booking-resend', fn (Request $request) => Limit::perMinute(5)->by('br|'.$request->ip()));

        // Booking writes are the expensive, contended path.
        RateLimiter::for('booking', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()));
    }
}
