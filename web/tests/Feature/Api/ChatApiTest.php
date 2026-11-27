<?php

namespace Tests\Feature\Api;

use App\Enums\AppointmentStatus;
use App\Enums\ConsultationMode;
use App\Models\Appointment;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatApiTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private User $patient;

    private Appointment $appointment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->doctor = $this->doctor();
        $this->patient = $this->patient();
        $this->appointment = app(BookingService::class)->book($this->patient, $this->doctor, $this->slot(3, '10:00'), ConsultationMode::Video);
    }

    private function open(User $as): int
    {
        Sanctum::actingAs($as);

        return $this->postJson('/api/v1/chat/conversations', ['appointment_id' => $this->appointment->id])->assertOk()->json('data.id');
    }

    private function say(User $as, int $conversation, string $body, ?string $clientId = null)
    {
        Sanctum::actingAs($as);

        return $this->postJson("/api/v1/chat/conversations/{$conversation}/messages", ['body' => $body, 'client_id' => $clientId]);
    }

    public function test_patient_and_doctor_exchange_messages_with_read_receipts_and_unread_counts(): void
    {
        $id = $this->open($this->patient);
        $this->say($this->patient, $id, 'Hello doctor, I have a question.')->assertCreated()->assertJsonPath('data.mine', true)->assertJsonPath('data.read', false);
        $this->say($this->patient, $id, 'It is about my reports.')->assertCreated();

        Sanctum::actingAs($this->doctor);
        $this->getJson('/api/v1/chat/unread')->assertJsonPath('data.unread', 2);
        $list = $this->getJson('/api/v1/chat/conversations')->assertOk();
        $list->assertJsonPath('data.0.unread', 2)->assertJsonPath('data.0.other.name', $this->patient->name)->assertJsonPath('meta.unread', 2);
        $this->assertSame('It is about my reports.', $list->json('data.0.last_message.preview'));

        $msgs = $this->getJson("/api/v1/chat/conversations/{$id}/messages")->assertOk();
        $msgs->assertJsonPath('meta.can_send', true)->assertJsonCount(2, 'data')->assertJsonPath('data.0.mine', false)->assertJsonPath('data.0.body', 'Hello doctor, I have a question.');

        $this->postJson("/api/v1/chat/conversations/{$id}/read")->assertOk()->assertJsonPath('meta.unread', 0);
        $this->say($this->doctor, $id, 'Of course, go ahead.')->assertCreated();

        Sanctum::actingAs($this->patient);
        $seen = $this->getJson("/api/v1/chat/conversations/{$id}/messages")->json('data');
        $this->assertTrue($seen[0]['read'], 'the doctor read the first message');
        $this->assertNotNull($seen[0]['read_at']);
        $this->assertFalse($seen[2]['read'] && $seen[2]['mine'], 'the doctor reply is not mine');
        $this->getJson('/api/v1/chat/unread')->assertJsonPath('data.unread', 1);
    }

    public function test_messages_come_back_oldest_first_and_poll_for_new_ones_and_page_back(): void
    {
        $id = $this->open($this->patient);
        foreach (range(1, 5) as $i) {
            $this->say($this->patient, $id, "m{$i}");
        }

        Sanctum::actingAs($this->doctor);
        $page = $this->getJson("/api/v1/chat/conversations/{$id}/messages?limit=2")->json();
        $this->assertSame(['m4', 'm5'], array_column($page['data'], 'body'));
        $this->assertTrue($page['meta']['has_more']);

        $older = $this->getJson("/api/v1/chat/conversations/{$id}/messages?limit=2&before={$page['data'][0]['id']}")->json('data');
        $this->assertSame(['m2', 'm3'], array_column($older, 'body'));

        $lastSeen = $page['data'][1]['id'];
        $this->say($this->patient, $id, 'm6');
        Sanctum::actingAs($this->doctor);
        $this->assertSame(['m6'], array_column($this->getJson("/api/v1/chat/conversations/{$id}/messages?after={$lastSeen}")->json('data'), 'body'));
    }

    public function test_a_retried_send_with_the_same_client_id_is_stored_once(): void
    {
        $id = $this->open($this->patient);

        $first = $this->say($this->patient, $id, 'Only once', 'cid-1')->assertCreated()->json('data.id');
        $second = $this->say($this->patient, $id, 'Only once', 'cid-1')->assertStatus(201)->json('data.id');

        $this->assertSame($first, $second);
        $this->assertSame(1, ChatMessage::count());
    }

    public function test_strangers_cannot_read_send_or_mark_read(): void
    {
        $id = $this->open($this->patient);
        $this->say($this->patient, $id, 'private');
        $stranger = $this->patient();
        $otherDoctor = $this->doctor();

        foreach ([$stranger, $otherDoctor] as $user) {
            Sanctum::actingAs($user);
            $this->getJson("/api/v1/chat/conversations/{$id}/messages")->assertNotFound();
            $this->postJson("/api/v1/chat/conversations/{$id}/messages", ['body' => 'hi'])->assertNotFound();
            $this->postJson("/api/v1/chat/conversations/{$id}/read")->assertNotFound();
            $this->assertSame([], $this->getJson('/api/v1/chat/conversations')->json('data'));
        }
        $this->assertSame(1, ChatMessage::count());
    }

    public function test_admins_cannot_use_chat_at_all(): void
    {
        $id = $this->open($this->patient);
        Sanctum::actingAs($this->admin());

        $this->getJson('/api/v1/chat/conversations')->assertForbidden();
        $this->getJson("/api/v1/chat/conversations/{$id}/messages")->assertForbidden();
    }

    public function test_you_cannot_open_a_chat_for_an_appointment_that_is_not_yours_or_not_confirmed(): void
    {
        Sanctum::actingAs($this->patient());
        $this->postJson('/api/v1/chat/conversations', ['appointment_id' => $this->appointment->id])->assertNotFound();

        // A held-but-unpaid or cancelled appointment gives no access.
        app(BookingService::class)->cancel($this->appointment, $this->patient, 'changed my mind');
        Sanctum::actingAs($this->patient);
        $this->postJson('/api/v1/chat/conversations', ['appointment_id' => $this->appointment->id])->assertStatus(403)->assertJsonPath('error.code', 'chat_not_allowed');
        $this->assertSame(0, Conversation::count());
    }

    public function test_after_the_appointment_ends_history_stays_but_sending_stops_after_the_follow_up_window(): void
    {
        $id = $this->open($this->patient);
        $this->say($this->patient, $id, 'before');
        $this->appointment->forceFill(['status' => AppointmentStatus::Completed, 'completed_at' => now()])->save();

        $this->say($this->doctor, $id, 'follow-up within the window')->assertCreated();

        $this->travel(15)->days();
        $this->say($this->patient, $id, 'too late')->assertStatus(403)->assertJsonPath('error.code', 'chat_closed');
        Sanctum::actingAs($this->patient);
        $r = $this->getJson("/api/v1/chat/conversations/{$id}/messages")->assertOk();
        $r->assertJsonPath('meta.can_send', false)->assertJsonCount(2, 'data');
    }

    public function test_message_validation(): void
    {
        $id = $this->open($this->patient);

        $this->say($this->patient, $id, '   ')->assertStatus(422);
        $this->say($this->patient, $id, str_repeat('x', 2001))->assertStatus(422)->assertJsonPath('error.code', 'invalid_message');
        $r = $this->say($this->patient, $id, "Hi\x00 there\x07")->assertCreated();
        $this->assertSame('Hi there', $r->json('data.body'), 'control characters are stripped');
        $this->say($this->patient, $id, '<script>alert(1)</script>')->assertCreated(); // stored as text; clients render text only
    }

    public function test_the_recipient_gets_a_generic_push_only_notification_without_the_message_text(): void
    {
        $id = $this->open($this->patient);
        $this->doctor->notifications()->delete();
        // A push-only message has no channel at all unless push is on and the doctor has a registered device.
        config(['doctorapp.fcm.enabled' => true]);
        \App\Models\DeviceToken::create(['user_id' => $this->doctor->id, 'token' => 'doctor-phone', 'platform' => 'android']);
        \Illuminate\Support\Facades\Notification::fake();

        $this->say($this->patient, $id, 'My blood sugar is 250');

        \Illuminate\Support\Facades\Notification::assertSentTo($this->doctor, \App\Notifications\EventNotification::class, function ($n, $channels) {
            return $n->kind === 'chat_message' && $n->pushOnly && ! str_contains($n->body, '250') && $n->data['route'] === '/doctor/chat/'.$n->data['conversation_id'];
        });
        $this->assertSame(0, $this->doctor->notifications()->count(), 'no inbox row per message');
    }

    public function test_the_conversation_list_only_shows_threads_with_messages(): void
    {
        $this->open($this->patient);
        Sanctum::actingAs($this->patient);
        $this->assertSame([], $this->getJson('/api/v1/chat/conversations')->json('data'));
    }

    public function test_message_text_is_encrypted_at_rest_but_reads_normally(): void
    {
        $id = $this->open($this->patient);
        $this->say($this->patient, $id, 'My secret symptom: chest pain')->assertCreated()->assertJsonPath('data.body', 'My secret symptom: chest pain');

        $raw = \Illuminate\Support\Facades\DB::table('chat_messages')->value('body');
        $this->assertStringStartsWith('enc:v1:', $raw);
        $this->assertStringNotContainsString('chest pain', $raw);

        Sanctum::actingAs($this->doctor);
        $this->getJson("/api/v1/chat/conversations/{$id}/messages")->assertOk()->assertJsonPath('data.0.body', 'My secret symptom: chest pain');
        $this->getJson('/api/v1/chat/conversations')->assertJsonPath('data.0.last_message.preview', 'My secret symptom: chest pain');
    }

    public function test_messages_stored_before_encryption_still_read_and_can_be_converted(): void
    {
        $id = $this->open($this->patient);
        \Illuminate\Support\Facades\DB::table('chat_messages')->insert(['conversation_id' => $id, 'sender_id' => $this->patient->id, 'body' => 'Old plain message', 'created_at' => now()]);
        $this->say($this->patient, $id, 'New message')->assertCreated();

        Sanctum::actingAs($this->doctor);
        $bodies = collect($this->getJson("/api/v1/chat/conversations/{$id}/messages")->assertOk()->json('data'))->pluck('body')->all();
        $this->assertContains('Old plain message', $bodies);

        $this->artisan('chat:encrypt-existing')->expectsOutputToContain('Encrypted 1 message')->assertSuccessful();
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('chat_messages')->where('body', 'not like', 'enc:v1:%')->count());
        $this->artisan('chat:encrypt-existing')->expectsOutputToContain('Encrypted 0 message')->assertSuccessful(); // safe to run again

        $bodies = collect($this->getJson("/api/v1/chat/conversations/{$id}/messages")->assertOk()->json('data'))->pluck('body')->all();
        $this->assertContains('Old plain message', $bodies);
        $this->assertContains('New message', $bodies);
    }

    public function test_an_undecryptable_message_shows_nothing_instead_of_ciphertext_or_an_error(): void
    {
        $id = $this->open($this->patient);
        \Illuminate\Support\Facades\DB::table('chat_messages')->insert(['conversation_id' => $id, 'sender_id' => $this->patient->id, 'body' => 'enc:v1:not-a-valid-payload', 'created_at' => now()]);

        $this->assertSame('', ChatMessage::firstOrFail()->body);
    }
}
