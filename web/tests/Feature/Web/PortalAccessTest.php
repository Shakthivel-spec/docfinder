<?php

namespace Tests\Feature\Web;

use App\Models\Permission;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Server-side role gating: hiding a link is not security, so every area is probed with the wrong role. */
class PortalAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_reach_the_console_and_its_write_actions(): void
    {
        $this->seed(PlatformSeeder::class);

        foreach ([$this->patient(), $this->doctor()] as $user) {
            foreach (['/admin', '/admin/doctors', '/admin/patients', '/admin/patients/create', '/admin/settings', '/admin/audit'] as $url) {
                $this->app['auth']->forgetGuards();
                $this->actingAs($user)->get($url)->assertForbidden("{$user->role->value} must not reach {$url}");
            }
            $this->actingAs($user)->post('/admin/doctors', [])->assertForbidden();
            $this->actingAs($user)->post('/admin/patients', [])->assertForbidden();
            $this->actingAs($user)->put('/admin/settings', [])->assertForbidden();
            $this->actingAs($user)->post('/admin/specialties', [])->assertForbidden();
        }
    }

    public function test_admin_permissions_restrict_individual_admin_screens(): void
    {
        $this->seed(PlatformSeeder::class);
        $limited = $this->admin(false);
        $limited->permissions()->attach(Permission::whereIn('key', ['manage_doctors', 'view_reports'])->pluck('id'));
        $this->actingAs($limited);

        // Granted
        $this->get('/admin')->assertOk();
        $this->get('/admin/doctors')->assertOk();
        $this->get('/admin/reports')->assertOk();

        // Not granted
        foreach (['/admin/settings', '/admin/specialties', '/admin/patients', '/admin/appointments', '/admin/payments', '/admin/notifications', '/admin/admins', '/admin/audit'] as $url) {
            $this->get($url)->assertForbidden("limited admin must not open {$url}");
        }
        $this->put('/admin/settings', [])->assertForbidden();
        $this->post('/admin/admins', ['name' => 'x', 'email' => 'x@example.com', 'password' => 'Secret12345'])->assertForbidden();
    }

    public function test_navigation_only_lists_what_the_admin_may_open(): void
    {
        $this->seed(PlatformSeeder::class);
        $limited = $this->admin(false);
        $limited->permissions()->attach(Permission::where('key', 'view_reports')->pluck('id'));

        $html = $this->actingAs($limited)->get('/admin')->assertOk()->getContent();

        $this->assertStringContainsString('Reports', $html);
        $this->assertStringNotContainsString('Admin users', $html);
        $this->assertStringNotContainsString('>Settings<', $html);
    }

    public function test_super_admin_passes_every_permission_check(): void
    {
        $this->seed(PlatformSeeder::class);
        $super = $this->admin(true);

        foreach (array_keys(Permission::CATALOG) as $key) {
            $this->assertTrue($super->hasPermission($key), $key);
        }
        $this->assertFalse($this->patient()->hasPermission('manage_doctors'));
        $this->assertFalse($this->doctor()->hasPermission('manage_doctors'));
    }

    public function test_role_and_status_cannot_be_mass_assigned(): void
    {
        $user = new \App\Models\User(['name' => 'x', 'email' => 'x@example.com', 'role' => 'admin', 'status' => 'active', 'is_super_admin' => true]);

        $this->assertNull($user->getRawOriginal('role'));
        $this->assertFalse((bool) $user->is_super_admin);
        $this->assertNotSame(\App\Enums\Role::Admin, $user->role);
    }
}
