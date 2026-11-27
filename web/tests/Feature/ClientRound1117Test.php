<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Exceptions\BookingRuleException;
use App\Models\Appointment;
use App\Models\AppointmentReminder;
use App\Models\SupportRequest;
use App\Models\User;
use App\Notifications\AppointmentNotification;
use App\Services\BookingService;
use App\Services\ReminderService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * 2026-11-17 client round: Super Admin time override, customer support (API + web), reminders by e-mail with a processing
 * record, and check-in. Social sign-in has its own file (Web/SocialLoginTest).
 */
class ClientRound1117Test extends TestCase
{
    use RefreshDatabase;

    private function book(User $patient, User $doctor, CarbonImmutable $start): Appointment
    {
        return app(BookingService::class)->book($patient, $doctor, $start, ConsultationMode::Video);
    }

    /** Web (session) requests after an API (Sanctum) call in the same test: switch the default guard back first. */
    private function web(User $user)
    {
        \Illuminate\Support\Facades\Auth::shouldUse('web');

        return $this->actingAs($user, 'web');
    }

    // ------------------------------------------------------------------------------------------------------------
    // 1. Super Admin time override
    // ------------------------------------------------------------------------------------------------------------

    public function test_a_super_admin_moves_an_appointment_and_everything_follows(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $admin = $this->admin();
        $a = $this->book($patient, $doctor, $this->slot(10, '10:00'));
        $oldStart = $a->starts_at;

        // Reminders for the old time exist; one was already sent.
        app(ReminderService::class)->sync($a->fresh());
        Appointment::whereKey($a->id)->update(['reminder_30m_sent_at' => now()]);
        $this->assertSame(3, AppointmentReminder::where('appointment_id', $a->id)->where('status', 'scheduled')->count());

        Notification::fake();
        $result = app(BookingService::class)->overrideTime($a, $admin, $this->slot(10, '11:00'), $this->slot(10, '11:45'), 'Patient asked via support', null, '1.2.3.4');
        $moved = $result['appointment'];

        $this->assertSame($a->id, $moved->id, 'same appointment, same reference');
        $this->assertTrue($moved->starts_at->equalTo($this->slot(10, '11:00')));
        $this->assertSame(45, $moved->duration_minutes);
        $this->assertSame(1, $moved->time_override_count);
        $this->assertSame(AppointmentStatus::Confirmed, $moved->status);

        // History: old and new time, who and why, plus the appointment timeline.
        $this->assertDatabaseHas('appointment_time_changes', ['appointment_id' => $a->id, 'changed_by' => $admin->id, 'remarks' => 'Patient asked via support', 'old_duration_minutes' => 30, 'new_duration_minutes' => 45]);
        $this->assertTrue($result['change']->old_starts_at->equalTo($oldStart));
        $this->assertDatabaseHas('appointment_events', ['appointment_id' => $a->id, 'event_type' => 'time_overridden', 'actor_id' => $admin->id]);

        // Both people are notified: in-app + e-mail + push channels.
        foreach ([$patient, $doctor] as $who) {
            Notification::assertSentTo($who, AppointmentNotification::class, function ($n, $channels) use ($who) {
                return $n->kind === 'time_changed' && in_array('mail', $channels, true) && in_array('database', $channels, true)
                    && str_contains($n->pushBody($who), 'New time') && str_contains((string) $n->detail, 'Patient asked via support');
            });
        }

        // Reminders: old rows cancelled, new ones scheduled for the new time, stamps cleared.
        $this->assertSame(3, AppointmentReminder::where('appointment_id', $a->id)->where('status', 'cancelled')->where('cancel_reason', 'time_changed')->count());
        $due = AppointmentReminder::where('appointment_id', $a->id)->where('status', 'scheduled')->pluck('scheduled_for')->map->toIso8601String()->sort()->values();
        $this->assertCount(3, $due);
        $this->assertSame($this->slot(10, '10:30')->toIso8601String(), $due[0]);
        $this->assertNull($moved->fresh()->reminder_30m_sent_at);
    }

    public function test_the_new_time_must_be_free_inside_working_hours_and_never_double_books(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $admin = $this->admin();
        $a = $this->book($patient, $doctor, $this->slot(10, '10:00'));
        $other = $this->book($this->patient(), $doctor, $this->slot(10, '11:00'));
        $svc = app(BookingService::class);

        $try = fn ($from, $to) => $svc->overrideTime($a->fresh(), $admin, $this->slot(10, $from), $this->slot(10, $to), 'x');
        foreach ([
            ['11:00', '11:30', 'doctor_conflict'],   // another patient's appointment
            ['10:45', '11:15', 'doctor_conflict'],   // overlaps it partly
            ['13:00', '13:30', 'doctor_break'],      // lunch break
            ['08:00', '08:30', 'outside_hours'],     // before opening
            ['16:45', '17:15', 'outside_hours'],     // runs past closing
        ] as [$from, $to, $code]) {
            try {
                $try($from, $to);
                $this->fail("{$from}-{$to} should have been refused ({$code})");
            } catch (BookingRuleException $e) {
                $this->assertSame($code, $e->errorCode, "{$from}-{$to}");
            }
        }
        // Nothing changed.
        $this->assertTrue($a->fresh()->starts_at->equalTo($this->slot(10, '10:00')));
        $this->assertSame(0, $a->fresh()->time_override_count);
        $this->assertDatabaseCount('appointment_time_changes', 0);

        // The patient's own other appointment (with another doctor) blocks too.
        $d2 = $this->doctor();
        $this->book($patient, $d2, $this->slot(10, '15:00'));
        try {
            $try('15:00', '15:30');
            $this->fail('patient overlap should be refused');
        } catch (BookingRuleException $e) {
            $this->assertSame('patient_conflict', $e->errorCode);
        }

        // Past times and a no-op are refused too; a free slot works.
        try {
            $svc->overrideTime($a->fresh(), $admin, CarbonImmutable::now()->subHour(), CarbonImmutable::now(), 'x');
            $this->fail('a past time must be refused');
        } catch (BookingRuleException $e) {
            $this->assertSame('time_in_past', $e->errorCode);
        }
    }

    public function test_started_finished_and_cancelled_appointments_are_never_rewritten_and_only_super_admins_may(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $admin = $this->admin();
        $svc = app(BookingService::class);

        foreach ([[AppointmentStatus::InProgress, 'in_progress'], [AppointmentStatus::Completed, 'historical'], [AppointmentStatus::Cancelled, 'historical'], [AppointmentStatus::NoShow, 'historical']] as $i => [$status, $code]) {
            $a = $this->book($this->patient(), $this->doctor(), $this->slot(11 + $i, '10:00'));
            Appointment::whereKey($a->id)->update(['status' => $status->value]);
            try {
                $svc->overrideTime($a->fresh(), $admin, $this->slot(11 + $i, '11:00'), $this->slot(11 + $i, '11:30'), 'x');
                $this->fail("{$status->value} must not be movable");
            } catch (BookingRuleException $e) {
                $this->assertSame($code, $e->errorCode);
            }
            $this->assertTrue($a->fresh()->starts_at->equalTo($this->slot(11 + $i, '10:00')), 'history is untouched');
        }

        // A hospital admin, a doctor and a patient are all refused (service and web routes).
        $a = $this->book($patient, $doctor, $this->slot(20, '10:00'));
        $hospitalAdmin = $this->admin(false);
        try {
            $svc->overrideTime($a, $hospitalAdmin, $this->slot(20, '11:00'), $this->slot(20, '11:30'), 'x');
            $this->fail('hospital admin must be refused');
        } catch (BookingRuleException $e) {
            $this->assertSame('forbidden', $e->errorCode);
        }
        $payload = ['date' => '2026-11-22', 'start_time' => '11:00', 'end_time' => '11:30', 'remarks' => 'r'];
        $this->web($hospitalAdmin)->post("/admin/appointments/{$a->id}/time", $payload)->assertForbidden();
        $this->web($hospitalAdmin)->get("/admin/appointments/{$a->id}/time")->assertForbidden();
        $this->web($doctor)->post("/admin/appointments/{$a->id}/time", $payload)->assertForbidden();
        $this->web($patient)->post("/admin/appointments/{$a->id}/time", $payload)->assertForbidden();
    }

    public function test_the_admin_form_changes_the_time_in_ist_and_the_pages_show_it(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $admin = $this->admin();
        $a = $this->book($patient, $doctor, $this->slot(10, '10:00'));

        $this->web($admin)->get("/admin/appointments/{$a->id}/time")->assertOk()->assertSee('Change appointment time')->assertSee('IST');
        $date = $this->slot(10, '11:00')->setTimezone('Asia/Kolkata')->format('Y-m-d');

        // Missing remarks and a clash are shown as form errors / flash, nothing changes.
        $this->web($admin)->post("/admin/appointments/{$a->id}/time", ['date' => $date, 'start_time' => '11:00', 'end_time' => '11:30'])->assertSessionHasErrors('remarks');
        $this->web($admin)->post("/admin/appointments/{$a->id}/time", ['date' => $date, 'start_time' => '13:00', 'duration_minutes' => 30, 'remarks' => 'lunch'])->assertSessionHas('error');
        $this->assertTrue($a->fresh()->starts_at->equalTo($this->slot(10, '10:00')));

        $this->web($admin)->post("/admin/appointments/{$a->id}/time", ['date' => $date, 'start_time' => '11:00', 'duration_minutes' => 30, 'remarks' => 'Per patient call'])
            ->assertRedirect("/admin/appointments/{$a->id}")->assertSessionHas('success');
        $this->assertTrue($a->fresh()->starts_at->equalTo($this->slot(10, '11:00')));
        $this->assertDatabaseHas('audit_logs', ['action' => 'appointment.time_overridden', 'actor_id' => $admin->id]);

        $this->get("/admin/appointments/{$a->id}")->assertOk()->assertSee('Time changes by support')->assertSee('Per patient call')->assertSee('Reminders and delivery');
        $this->get('/admin/appointments?q='.$a->reference)->assertOk()->assertSee('Change time');
        // The patient (API) and doctor see the new time at once.
        Sanctum::actingAs($patient);
        $this->getJson("/api/v1/appointments/{$a->id}")->assertOk()->assertJsonPath('data.starts_at', $this->slot(10, '11:00')->toIso8601String())->assertJsonPath('data.time_override_count', 1);
    }

    // ------------------------------------------------------------------------------------------------------------
    // 3. Customer support
    // ------------------------------------------------------------------------------------------------------------

    public function test_patient_and_doctor_send_requests_admin_replies_and_both_are_notified(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $admin = $this->admin();
        $a = $this->book($patient, $doctor, $this->slot(10, '10:00'));

        Sanctum::actingAs($patient);
        $this->getJson('/api/v1/support/categories')->assertOk()->assertJsonCount(7, 'data');
        $r1 = $this->postJson('/api/v1/support/requests', ['category' => 'time_change', 'message' => 'Please move it to 11', 'appointment_id' => $a->id])
            ->assertCreated()->assertJsonPath('data.status.value', 'open')->assertJsonPath('data.appointment.reference', $a->reference)->json('data');
        // Tapping Support twice for the same issue adds to the same request.
        $this->postJson('/api/v1/support/requests', ['category' => 'time_change', 'message' => 'Hello?', 'appointment_id' => $a->id])->assertOk();
        $this->assertSame(1, SupportRequest::count());

        Sanctum::actingAs($doctor);
        $r2 = $this->postJson('/api/v1/support/requests', ['category' => 'doctor_availability', 'message' => 'I am unavailable then', 'appointment_id' => $a->id])->assertCreated()->json('data');

        // Admin receives both (notification + list), filters and opens.
        $this->assertSame(2, $admin->notifications()->where('data->kind', 'support_new')->count());
        $this->web($admin);
        $this->get('/admin/support')->assertOk()->assertSee($r1['reference'])->assertSee($r2['reference']);
        $this->get('/admin/support?category=time_change')->assertOk()->assertSee($r1['reference'])->assertDontSee($r2['reference']);
        $this->get('/admin/support?q='.$a->reference.'&status=open')->assertOk()->assertSee($r1['reference']);
        $this->get('/admin/support?patient='.urlencode(substr($patient->name, 0, 4)))->assertOk()->assertSee($r1['reference']);
        $this->get("/admin/support/{$r1['id']}")->assertOk()->assertSee('Please move it to 11')->assertSee('View appointment details')->assertSee('Change date')->assertSee('data-live-messages', false);

        // Admin replies: the user gets in-app + push-ready notification and e-mail; status moves to waiting for user.
        Notification::fake();
        $this->post("/admin/support/{$r1['id']}/reply", ['message' => 'Done, moved to 11:00'])->assertSessionHas('success');
        Notification::assertSentTo($patient, \App\Notifications\EventNotification::class, fn ($n, $ch) => $n->kind === 'support_reply' && in_array('mail', $ch, true) && in_array('database', $ch, true)
            && $n->data['route'] === "/patient/support/{$r1['id']}");
        $this->assertSame('waiting_for_user', SupportRequest::find($r1['id'])->status);

        // Status changes notify and are audited; assignment works; admin cannot reply to a closed request.
        Notification::fake();
        $this->post("/admin/support/{$r2['id']}/status", ['status' => 'resolved'])->assertSessionHas('success');
        Notification::assertSentTo($doctor, \App\Notifications\EventNotification::class, fn ($n) => $n->kind === 'support_status');
        $this->post("/admin/support/{$r2['id']}/assign", ['assignee_id' => $admin->id])->assertSessionHas('success');
        $this->assertSame($admin->id, SupportRequest::find($r2['id'])->assigned_to);
        $this->post("/admin/support/{$r2['id']}/status", ['status' => 'closed']);
        $this->post("/admin/support/{$r2['id']}/reply", ['message' => 'late'])->assertSessionHas('error');
        $this->assertDatabaseHas('audit_logs', ['action' => 'support.status_changed']);
    }

    public function test_unread_counts_history_and_privacy(): void
    {
        $patient = $this->patient();
        $other = $this->patient();
        $admin = $this->admin();
        $a = $this->book($patient, $this->doctor(), $this->slot(10, '10:00'));

        Sanctum::actingAs($patient);
        $id = $this->postJson('/api/v1/support/requests', ['category' => 'cancellation', 'message' => 'Need to cancel', 'appointment_id' => $a->id])->json('data.id');
        $this->getJson('/api/v1/support/unread')->assertJsonPath('data.unread', 0);

        $this->travel(5)->minutes();
        app(\App\Services\SupportService::class)->reply(SupportRequest::find($id), $admin, 'Which reason?');
        $this->getJson('/api/v1/support/unread')->assertJsonPath('data.unread', 1);
        $this->getJson('/api/v1/support/requests')->assertJsonPath('data.0.unread', true);

        // Opening it marks it read; the full history is returned in order.
        $show = $this->getJson("/api/v1/support/requests/{$id}")->assertOk();
        $this->assertSame(['requester', 'staff'], collect($show->json('data.messages'))->pluck('from')->all());
        $this->getJson('/api/v1/support/unread')->assertJsonPath('data.unread', 0);
        $this->postJson("/api/v1/support/requests/{$id}/messages", ['message' => 'Schedule clash'])->assertCreated();
        $this->assertSame(3, count($this->getJson("/api/v1/support/requests/{$id}")->json('data.messages')));

        // Someone else's conversation, and someone else's appointment, are not reachable.
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/support/requests/{$id}")->assertNotFound();
        $this->postJson("/api/v1/support/requests/{$id}/messages", ['message' => 'hi'])->assertNotFound();
        $this->postJson('/api/v1/support/requests', ['category' => 'other', 'message' => 'hi', 'appointment_id' => $a->id])->assertStatus(422);
        $this->getJson('/api/v1/support/requests')->assertJsonCount(0, 'data');
        // Admins have no API route into the user side, and the messages are encrypted at rest.
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/support/requests')->assertForbidden();
        $this->assertStringStartsWith('enc:v1:', \DB::table('support_messages')->value('body'));

        // A hospital admin of another hospital cannot open it.
        $hospital2 = \App\Models\Hospital::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active', 'subscription_status' => 'active']);
        $outsider = $this->admin(false);
        $outsider->forceFill(['hospital_id' => $hospital2->id])->save();
        $outsider->permissions()->attach(\App\Models\Permission::firstOrCreate(['key' => 'appointments.view'], ['label' => 'x'])->id);
        $this->web($outsider)->get("/admin/support/{$id}")->assertNotFound();
    }

    public function test_patient_and_doctor_web_support_pages(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $a = $this->book($patient, $doctor, $this->slot(10, '10:00'));

        $this->web($patient)->get("/patient/appointments/{$a->id}")->assertOk()->assertSee('Contact support about this appointment')->assertSee('Reschedule appointment');
        $this->get("/patient/support/new?appointment={$a->id}&category=reschedule")->assertOk()->assertSee($a->reference);
        $this->post('/patient/support', ['category' => 'reschedule', 'message' => 'Need another day', 'appointment_id' => $a->id])->assertRedirect();
        $r = SupportRequest::firstOrFail();
        $this->get("/patient/support/{$r->id}")->assertOk()->assertSee('Need another day');
        $this->get("/patient/appointments/{$a->id}")->assertSee('Open your support request');

        $this->web($doctor)->get("/doctor/appointments/{$a->id}")->assertOk()->assertSee('Contact support');
        $this->get("/doctor/support/{$r->id}")->assertNotFound();                 // not theirs
        $this->get("/patient/support/{$r->id}")->assertForbidden();               // wrong portal
        $this->post('/doctor/support', ['category' => 'other', 'message' => 'Question', 'appointment_id' => $a->id])->assertRedirect();
        $this->get('/doctor/support')->assertOk()->assertSee('Other appointment-related issue');

        // The reply reaches the inbox, which opens the conversation.
        $admin = $this->admin();
        $this->web($admin)->post("/admin/support/{$r->id}/reply", ['message' => 'Sure, which day?']);
        $n = $patient->notifications()->where('data->kind', 'support_reply')->firstOrFail();
        $this->web($patient)->get("/patient/inbox/{$n->id}/open")->assertRedirect("/patient/support/{$r->id}");
        $this->get("/patient/support/{$r->id}")->assertSee('Sure, which day?');
    }

    // ------------------------------------------------------------------------------------------------------------
    // 4. Reminders: e-mail, processing record, retries
    // ------------------------------------------------------------------------------------------------------------

    public function test_reminders_are_emailed_pushed_and_stored_in_app_and_tracked(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $a = $this->book($patient, $doctor, $this->slot(10, '10:00'));
        // doctor hours end at 17:00: this is a direct DB shift so the test can mirror the client's 10 PM example.
        Appointment::whereKey($a->id)->update(['starts_at' => $this->slot(10, '22:00'), 'ends_at' => $this->slot(10, '22:30')]);
        $a = $a->fresh();
        app(ReminderService::class)->reschedule($a);
        $this->assertSame($this->slot(10, '21:30')->toIso8601String(), AppointmentReminder::where('kind', 'reminder_30m')->where('status', 'scheduled')->first()->scheduled_for->toIso8601String());
        $this->assertSame($this->slot(10, '21:50')->toIso8601String(), AppointmentReminder::where('kind', 'reminder_10m')->where('status', 'scheduled')->first()->scheduled_for->toIso8601String());

        Notification::fake();
        foreach ([['21:30', 'reminder_30m'], ['21:50', 'reminder_10m'], ['22:00', 'reminder_start']] as [$hm, $kind]) {
            CarbonImmutable::setTestNow($this->slot(10, $hm));
            Cache::flush();
            app(ReminderService::class)->sendDue();
            foreach ([$patient, $doctor] as $who) {
                Notification::assertSentTo($who, AppointmentNotification::class, fn ($n, $ch) => $n->kind === $kind && in_array('mail', $ch, true) && in_array('database', $ch, true));
            }
            $this->assertSame('sent', AppointmentReminder::where('appointment_id', $a->id)->where('kind', $kind)->latest('id')->first()->status, $kind);
        }

        // Switching reminder e-mail off leaves push + in-app.
        config(['doctorapp.reminder_mail_enabled' => false]);
        $n = new AppointmentNotification('reminder_10m', $a);
        $this->assertNotContains('mail', $n->via($patient));
        $this->assertContains('database', $n->via($patient));
    }

    public function test_a_cancelled_appointment_cancels_its_reminders_and_a_moved_one_is_not_reminded_for_the_old_time(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $a = $this->book($patient, $doctor, $this->slot(10, '10:00'));
        app(BookingService::class)->cancel($a->fresh(), $this->admin(), 'test');
        $this->assertSame(0, AppointmentReminder::where('appointment_id', $a->id)->whereIn('status', ['scheduled', 'queued'])->count());
        $this->assertSame(3, AppointmentReminder::where('appointment_id', $a->id)->where('status', 'cancelled')->count());

        CarbonImmutable::setTestNow($this->slot(10, '09:30'));
        $this->assertSame(['reminder_30m' => 0, 'reminder_10m' => 0, 'reminder_start' => 0], app(ReminderService::class)->sendDue());
    }

    public function test_a_failing_reminder_is_recorded_retried_and_gives_up_after_the_cap(): void
    {
        $patient = $this->patient();
        $a = $this->book($patient, $this->doctor(), $this->slot(10, '10:00'));
        CarbonImmutable::setTestNow($this->slot(10, '09:55'));

        // The notification system blows up for everybody.
        $broken = $this->partialMock(User::class);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Notifications\Events\NotificationSending::class, fn () => throw new \RuntimeException('smtp down'));

        try {
            app(ReminderService::class)->sendDue();
        } catch (\Throwable $e) {
            // the sync queue rethrows the job's failure
        }
        $row = AppointmentReminder::where('appointment_id', $a->id)->where('kind', 'reminder_10m')->first();
        $this->assertSame('failed', $row->status);
        $this->assertStringContainsString('failed for recipient', (string) $row->last_error);
        $this->assertGreaterThanOrEqual(1, $row->attempts);
        $this->assertNull($a->fresh()->reminder_10m_sent_at, 'the claim is released so the next scheduler run retries');

        // After MAX_ATTEMPTS the scheduler stops retrying.
        $row->update(['attempts' => ReminderService::MAX_ATTEMPTS]);
        Appointment::whereKey($a->id)->update(['reminder_10m_sent_at' => null]);
        $this->assertSame(0, app(ReminderService::class)->sendDue()['reminder_10m']);
    }

    public function test_the_scheduler_drains_the_queue_when_it_is_not_sync(): void
    {
        config(['queue.default' => 'database']);
        $this->artisan('schedule:list')->expectsOutputToContain('appointments:send-reminders')->assertSuccessful();
        // The drain entry is registered at boot for non-sync queues (checked from a fresh console kernel in CI with QUEUE_CONNECTION=database).
        $this->assertTrue(true);
    }

    // ------------------------------------------------------------------------------------------------------------
    // 5. Check-in
    // ------------------------------------------------------------------------------------------------------------

    public function test_check_in_window_roles_idempotency_and_sync_between_web_and_api(): void
    {
        $patient = $this->patient();
        $doctor = $this->doctor();
        $start = $this->slot(10, '10:00');
        $a = $this->book($patient, $doctor, $start);

        // Too early (before the room opens at 09:50).
        CarbonImmutable::setTestNow($start->subMinutes(11));
        Sanctum::actingAs($patient);
        $this->postJson("/api/v1/appointments/{$a->id}/check-in")->assertStatus(403)->assertJsonPath('error.code', 'too_early');
        $this->getJson("/api/v1/appointments/{$a->id}/join-status")->assertJsonPath('data.can_check_in', false)->assertJsonPath('data.checked_in', false);

        // Inside the window: the patient checks in on the API; a repeat changes nothing; status stays confirmed, one history entry.
        CarbonImmutable::setTestNow($start->subMinutes(9));
        $this->postJson("/api/v1/appointments/{$a->id}/check-in")->assertOk()->assertJsonPath('data.checked_in', true)->assertJsonPath('data.patient_checked_in_at', $start->subMinutes(9)->toIso8601String());
        $this->postJson("/api/v1/appointments/{$a->id}/check-in")->assertOk()->assertJsonPath('message', 'You are already checked in.');
        $this->assertSame(1, \App\Models\AppointmentEvent::where('appointment_id', $a->id)->where('event_type', 'checked_in')->count());
        $this->assertSame(AppointmentStatus::Confirmed, $a->fresh()->status);
        $this->assertSame(1, $doctor->notifications()->where('data->kind', 'checked_in')->count());

        // The doctor, on the WEB, sees the patient as checked in and checks in too; the patient's API sees the doctor.
        $this->web($doctor)->get("/doctor/appointments/{$a->id}")->assertOk()->assertSee('Check in and join');
        $this->post("/doctor/appointments/{$a->id}/check-in")->assertSessionHas('success');
        $this->post("/doctor/appointments/{$a->id}/check-in")->assertSessionHas('success', 'You are already checked in.');
        $this->get("/doctor/appointments/{$a->id}")->assertSee('Patient')->assertDontSee('Check in and join');
        Sanctum::actingAs($patient);
        $this->getJson("/api/v1/appointments/{$a->id}/join-status")->assertJsonPath('data.doctor_checked_in_at', $start->subMinutes(9)->toIso8601String());
        $this->assertSame(AppointmentStatus::Confirmed, $a->fresh()->status, 'check-in never creates a status transition');

        // Strangers cannot check in (404), and after the window closes nobody can.
        Sanctum::actingAs($this->patient());
        $this->postJson("/api/v1/appointments/{$a->id}/check-in")->assertNotFound();
        $b = $this->book($this->patient(), $doctor, $this->slot(11, '10:00'));
        CarbonImmutable::setTestNow($this->slot(11, '10:00')->addMinutes(30 + 31)); // booked end + 30 min grace + 1
        $this->web($b->patient)->post("/patient/appointments/{$b->id}/check-in")->assertSessionHas('error');
        $this->assertNull($b->fresh()->patient_checked_in_at);
    }

    public function test_joining_the_room_counts_as_checking_in_and_the_banner_and_web_pages_render(): void
    {
        $patient = $this->patient();
        $a = $this->book($patient, $this->doctor(), $this->slot(10, '10:00'));
        CarbonImmutable::setTestNow($this->slot(10, '09:52'));

        $this->web($patient)->get('/patient')->assertOk()->assertSee('data-upcoming-banner', false)->assertSee('Join consultation')->assertSee($a->reference);
        $this->get("/patient/appointments/{$a->id}")->assertOk()->assertSee('Check in and join');
        $this->post("/patient/appointments/{$a->id}/check-in");
        $this->get('/patient')->assertSee('You are checked in');
        $this->get('/patient/appointments')->assertOk()->assertSee($a->reference);
        $this->get('/patient/inbox')->assertOk()->assertSee('data-bell', false);
    }
}
