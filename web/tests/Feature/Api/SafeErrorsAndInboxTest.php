<?php

namespace Tests\Feature\Api;

use App\Models\SystemError;
use App\Notifications\AppointmentNotification;
use App\Support\ErrorReporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SafeErrorsAndInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_unexpected_api_failure_returns_a_plain_message_and_a_reference_never_the_exception(): void
    {
        config(['app.debug' => true]); // even in debug mode the API must not leak
        Route::middleware('api')->get('api/v1/_boom', function () {
            throw new \RuntimeException('SQLSTATE[42S02]: Table doctorapp.secret_table missing, password=hunter2 for jane@example.com');
        });

        $res = $this->getJson('/api/v1/_boom')->assertStatus(500);

        $res->assertJsonPath('message', ErrorReporter::USER_MESSAGE)
            ->assertJsonPath('error.code', 'server_error');
        $body = $res->getContent();
        $this->assertStringNotContainsString('SQLSTATE', $body);
        $this->assertStringNotContainsString('secret_table', $body);
        $this->assertStringNotContainsString('hunter2', $body);
        $this->assertStringNotContainsString('trace', strtolower($body));

        // The developer can find it by the reference, and the stored text is scrubbed.
        $row = SystemError::where('reference', $res->json('error.reference'))->firstOrFail();
        $this->assertSame(\RuntimeException::class, $row->exception_class);
        $this->assertSame('/api/v1/_boom', $row->path);
        $this->assertStringNotContainsString('hunter2', $row->message);
        $this->assertStringNotContainsString('jane@example.com', $row->message);
    }

    public function test_expected_errors_keep_their_own_status_and_message(): void
    {
        $this->getJson('/api/v1/me')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
        $this->getJson('/api/v1/doctors/999999')->assertStatus(404);
        $this->postJson('/api/v1/auth/login', [])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->assertSame(0, SystemError::count(), 'user-caused outcomes are not server failures');
    }

    public function test_the_query_string_and_sql_bindings_are_not_stored(): void
    {
        Route::middleware('api')->get('api/v1/_boom2', fn () => throw new \RuntimeException('Boom (Connection: mysql, SQL: select * from users where email = x@y.com)'));
        $this->getJson('/api/v1/_boom2?token=abc123&email=x@y.com')->assertStatus(500);

        $row = SystemError::firstOrFail();
        $this->assertSame('/api/v1/_boom2', $row->path);
        $this->assertStringNotContainsString('select', $row->message);
        $this->assertStringNotContainsString('abc123', $row->message.$row->path);
    }

    private function notify($user, int $n = 3): void
    {
        for ($i = 0; $i < $n; $i++) {
            $user->notifications()->create([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'type' => AppointmentNotification::class,
                'data' => ['kind' => 'booked', 'title' => "T$i", 'body' => 'b'],
            ]);
        }
    }

    public function test_read_all_then_clear_all_empties_only_my_inbox(): void
    {
        $me = $this->patient();
        $other = $this->patient();
        $this->notify($me, 3);
        $this->notify($other, 2);
        Sanctum::actingAs($me);

        $this->getJson('/api/v1/notifications')->assertJsonPath('meta.unread', 3);
        $this->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('meta.unread', 0);
        $this->getJson('/api/v1/notifications')->assertJsonPath('meta.total', 3)->assertJsonPath('meta.unread', 0);

        $this->deleteJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.removed', 3);
        $this->getJson('/api/v1/notifications')->assertJsonPath('meta.total', 0);
        $this->assertSame(2, $other->notifications()->count(), "someone else's inbox is untouched");
    }

    public function test_one_notification_can_be_removed_but_not_someone_elses(): void
    {
        $me = $this->patient();
        $other = $this->patient();
        $this->notify($me, 2);
        $this->notify($other, 1);
        Sanctum::actingAs($me);

        $mine = $me->notifications()->first()->id;
        $this->deleteJson("/api/v1/notifications/$mine")->assertOk()->assertJsonPath('meta.unread', 1);
        $this->deleteJson('/api/v1/notifications/'.$other->notifications()->first()->id)->assertStatus(404);
        $this->assertSame(1, $other->notifications()->count());
        $this->deleteJson("/api/v1/notifications/$mine")->assertStatus(404); // already gone
    }
}
