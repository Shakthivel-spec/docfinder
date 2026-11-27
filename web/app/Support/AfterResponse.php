<?php

namespace App\Support;

/**
 * Runs slow side effects (sending e-mail and push) AFTER the HTTP response has gone out.
 *
 * With QUEUE_CONNECTION=sync a queued notification runs inside the request, so one slow SMTP or FCM call made the
 * payment-verify request take ~26 s and the app showed "can't connect" for a payment that had in fact succeeded.
 * Only HTTP requests on the sync queue are deferred; with a real queue driver the worker already does the sending, and
 * console commands, the scheduler and tests run it immediately (so behaviour there is unchanged and still testable).
 */
final class AfterResponse
{
    public static function run(callable $work): void
    {
        if (self::shouldDefer()) {
            app()->terminating($work);

            return;
        }

        $work();
    }

    public static function shouldDefer(): bool
    {
        return config('queue.default') === 'sync' && ! app()->runningInConsole();
    }
}
