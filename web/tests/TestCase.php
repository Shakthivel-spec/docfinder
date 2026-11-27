<?php

namespace Tests;

use App\Models\User;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Views render without needing compiled assets.
        $this->withoutVite();

        // Fixed "now": Monday 2026-11-02 09:30 Asia/Kolkata (04:00 UTC).
        CarbonImmutable::setTestNow('2026-11-02 04:00:00 UTC');
        app(SettingsService::class)->flush();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** UTC instant for "HH:MM" local (platform tz) on the day $daysAhead from the fixed now. */
    protected function slot(int $daysAhead, string $hm): CarbonImmutable
    {
        $tz = app(SettingsService::class)->timezone();

        // Anchored to the fixed start date (not "now"), so it stays stable when a test moves the clock.
        return CarbonImmutable::parse('2026-11-02', $tz)->startOfDay()->addDays($daysAhead)
            ->setTimeFromTimeString($hm)->utc();
    }

    protected function patient(array $attrs = []): User
    {
        return User::factory()->patient()->create($attrs);
    }

    protected function doctor(array $profile = [], bool $withHours = true): User
    {
        return User::factory()->doctor($profile, $withHours)->create();
    }

    protected function admin(bool $super = true): User
    {
        return User::factory()->admin($super)->create();
    }
}
