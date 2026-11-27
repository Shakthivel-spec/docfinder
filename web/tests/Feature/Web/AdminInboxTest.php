<?php

namespace Tests\Feature\Web;

use App\Models\User;
use App\Notifications\EventNotification;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Web parity for Read all / Clear all (the mobile app has the same behaviour on the API). */
class AdminInboxTest extends TestCase
{
    use RefreshDatabase;

    private function notify(User $u, int $n, ?string $route = null): void
    {
        for ($i = 0; $i < $n; $i++) {
            $u->notifications()->create([
                'id' => (string) Str::uuid(), 'type' => EventNotification::class,
                'data' => ['kind' => 'x', 'title' => "Title {$i}", 'body' => 'Body text', 'route' => $route],
            ]);
        }
    }

    public function test_unread_then_read_all_then_clear_all_with_the_action_still_available(): void
    {
        $this->seed(PlatformSeeder::class);
        $admin = $this->admin();
        $other = $this->admin();
        $this->notify($admin, 3);
        $this->notify($other, 2);
        $this->actingAs($admin);

        $this->get('/admin/inbox')->assertOk()->assertSee('Title 0')->assertSee('Read all')->assertSee('Clear all');
        $this->get('/admin')->assertOk()->assertSee('3 unread');

        $this->post('/admin/inbox/read-all')->assertSessionHas('success');
        $this->assertSame(0, $admin->unreadNotifications()->count());
        $this->get('/admin/inbox')->assertOk()->assertSee('Title 0')->assertDontSee('>Read all<', false)->assertSee('Clear all');

        $this->delete('/admin/inbox')->assertSessionHas('success');
        $this->assertSame(0, $admin->notifications()->count());
        $this->assertSame(2, $other->notifications()->count(), "another admin's inbox is untouched");
        $this->get('/admin/inbox')->assertSee("You're all caught up")->assertDontSee('Clear all');
    }

    public function test_one_notification_can_be_removed_but_not_someone_elses(): void
    {
        $admin = $this->admin();
        $other = $this->admin();
        $this->notify($admin, 2);
        $this->notify($other, 1);
        $this->actingAs($admin);

        $this->delete('/admin/inbox/'.$admin->notifications()->first()->id)->assertSessionHas('success');
        $this->assertSame(1, $admin->notifications()->count());
        $this->delete('/admin/inbox/'.$other->notifications()->first()->id)->assertNotFound();
        $this->assertSame(1, $other->notifications()->count());
    }

    public function test_opening_marks_it_read_and_only_goes_to_console_addresses(): void
    {
        $admin = $this->admin();
        $this->notify($admin, 1, '/admin/payments');
        $this->notify($admin, 1, 'https://evil.example/phish');
        $this->actingAs($admin);

        [$ok, $bad] = [$admin->notifications()->where('data->route', '/admin/payments')->first(), $admin->notifications()->where('data->route', 'https://evil.example/phish')->first()];
        $this->get("/admin/inbox/{$ok->id}/open")->assertRedirect('/admin/payments');
        $this->assertNotNull($ok->fresh()->read_at);
        $this->get("/admin/inbox/{$bad->id}/open")->assertRedirect('/admin/inbox');
    }

    public function test_every_admin_can_reach_their_own_inbox_without_a_permission(): void
    {
        $h = \App\Models\Hospital::create(['name' => 'H', 'slug' => 'h', 'status' => 'active', 'subscription_status' => 'active']);
        $limited = $this->admin(false);
        $limited->forceFill(['hospital_id' => $h->id])->save();

        $this->actingAs($limited)->get('/admin/inbox')->assertOk();
    }
}
