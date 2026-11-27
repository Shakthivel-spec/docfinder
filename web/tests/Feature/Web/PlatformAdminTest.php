<?php

namespace Tests\Feature\Web;

use App\Models\AdminRole;
use App\Models\Hospital;
use App\Models\Permission;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The super admin's platform screens: hospitals, plans, roles, and the hospital admin's own profile. */
class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformSeeder::class);
    }

    public function test_the_super_admin_creates_a_hospital_with_its_first_administrator(): void
    {
        $plan = SubscriptionPlan::create(['name' => 'Starter', 'slug' => 'starter', 'max_doctors' => 5]);
        $this->actingAs($this->admin());

        $this->post('/admin/hospitals', [
            'name' => 'City Care Hospital', 'city' => 'Chennai', 'status' => 'active', 'subscription_status' => 'active',
            'subscription_plan_id' => $plan->id,
            'admin_name' => 'Hema Admin', 'admin_email' => 'hema@citycare.test', 'admin_password' => 'Temp-Password-1',
        ])->assertRedirect('/admin/hospitals');

        $hospital = Hospital::where('name', 'City Care Hospital')->firstOrFail();
        $this->assertSame('city-care-hospital', $hospital->slug);
        $admin = User::where('email', 'hema@citycare.test')->firstOrFail();
        $this->assertSame($hospital->id, $admin->hospital_id);
        $this->assertFalse($admin->is_super_admin);
        $this->assertTrue($admin->must_change_password);
        $this->assertSame('hospital-admin', $admin->adminRole->key);
        $this->assertTrue($admin->hasPermission('doctors.create'));
        $this->assertFalse($admin->hasPermission('settings.view'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'hospital.created']);

        $this->get('/admin/hospitals')->assertOk()->assertSee('City Care Hospital')->assertSee('Chennai');
    }

    public function test_hospital_admins_cannot_reach_the_platform_screens(): void
    {
        $hospital = Hospital::create(['name' => 'H', 'slug' => 'h', 'status' => 'active', 'subscription_status' => 'active']);
        $ha = $this->admin(false);
        $ha->forceFill(['hospital_id' => $hospital->id, 'admin_role_id' => AdminRole::where('key', 'hospital-admin')->value('id')])->save();
        $this->actingAs($ha);

        foreach (['/admin/hospitals', '/admin/hospitals/create', '/admin/plans', '/admin/roles', '/admin/roles/create', '/admin/settings'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/admin/hospitals', ['name' => 'Rogue'])->assertForbidden();
        $this->post('/admin/hospitals/'.$hospital->id.'/toggle')->assertForbidden();
        $this->assertDatabaseMissing('hospitals', ['name' => 'Rogue']);
    }

    public function test_deactivating_a_hospital_is_audited_and_reversible(): void
    {
        $h = Hospital::create(['name' => 'H', 'slug' => 'h', 'status' => 'active', 'subscription_status' => 'active']);
        $this->actingAs($this->admin());

        $this->post("/admin/hospitals/{$h->id}/toggle")->assertSessionHas('success');
        $this->assertSame('inactive', $h->fresh()->status);
        $this->post("/admin/hospitals/{$h->id}/toggle");
        $this->assertSame('active', $h->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'hospital.deactivated']);
    }

    public function test_roles_are_configurable_and_built_in_roles_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin());

        $this->post('/admin/roles', ['name' => 'Billing', 'permissions' => ['payments.view', 'payments.update', 'reports.view']])->assertRedirect('/admin/roles');
        $role = AdminRole::where('name', 'Billing')->firstOrFail();
        $this->assertEqualsCanonicalizing(['payments.view', 'payments.update', 'reports.view'], $role->permissions()->pluck('key')->all());

        $this->post('/admin/roles', ['name' => 'Bad', 'permissions' => ['do.anything']])->assertSessionHasErrors('permissions.0');

        $this->put("/admin/roles/{$role->id}", ['name' => 'Billing', 'permissions' => ['payments.view']])->assertRedirect('/admin/roles');
        $this->assertSame(['payments.view'], $role->permissions()->pluck('key')->all());

        $builtIn = AdminRole::where('key', 'hospital-admin')->firstOrFail();
        $this->delete("/admin/roles/{$builtIn->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('admin_roles', ['key' => 'hospital-admin']);

        $this->delete("/admin/roles/{$role->id}")->assertSessionHas('success');
        $this->assertDatabaseMissing('admin_roles', ['name' => 'Billing']);
    }

    public function test_a_hospital_admin_edits_only_their_own_hospital_profile(): void
    {
        $mine = Hospital::create(['name' => 'Mine', 'slug' => 'mine', 'status' => 'active', 'subscription_status' => 'active']);
        $other = Hospital::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active', 'subscription_status' => 'active']);
        $ha = $this->admin(false);
        $ha->forceFill(['hospital_id' => $mine->id, 'admin_role_id' => AdminRole::where('key', 'hospital-admin')->value('id')])->save();

        $this->actingAs($ha)->get('/admin/hospital')->assertOk()->assertSee('Mine')->assertDontSee('Other');
        $this->put('/admin/hospital', ['name' => 'Mine Renamed', 'phone' => '+91 90000 11111', 'default_fee' => 450, 'id' => $other->id, 'hospital_id' => $other->id])->assertSessionHasNoErrors();

        $this->assertSame('Mine Renamed', $mine->fresh()->name);
        $this->assertSame(450, $mine->fresh()->settings['default_fee']);
        $this->assertSame('Other', $other->fresh()->name);
    }

    public function test_the_menu_shows_platform_items_only_to_the_super_admin(): void
    {
        $this->actingAs($this->admin());
        $this->get('/admin')->assertOk()->assertSee('Hospitals')->assertSee('Roles');

        $h = Hospital::create(['name' => 'H', 'slug' => 'h', 'status' => 'active', 'subscription_status' => 'active']);
        $ha = $this->admin(false);
        $ha->forceFill(['hospital_id' => $h->id, 'admin_role_id' => AdminRole::where('key', 'hospital-admin')->value('id')])->save();
        $this->app['auth']->forgetGuards();
        $this->actingAs($ha)->get('/admin')->assertOk()->assertDontSee('/admin/hospitals', false)->assertDontSee('/admin/roles', false)->assertSee('My hospital');
    }

    public function test_plan_screens_render_and_validate(): void
    {
        $this->actingAs($this->admin());

        $this->post('/admin/plans', ['name' => 'Growth', 'price_monthly' => 4999, 'max_doctors' => 20, 'features' => "Video\nReports", 'status' => 'active'])->assertRedirect('/admin/plans');
        $plan = SubscriptionPlan::where('name', 'Growth')->firstOrFail();
        $this->assertSame(['Video', 'Reports'], $plan->features);
        $this->post('/admin/plans', ['name' => '', 'price_monthly' => -1, 'status' => 'x'])->assertSessionHasErrors(['name', 'price_monthly', 'status']);
        $this->get('/admin/plans')->assertOk()->assertSee('Growth');
        $this->get("/admin/plans/{$plan->id}/edit")->assertOk();
        $this->get('/admin/hospitals/create')->assertOk();
        $this->get('/admin/roles/create')->assertOk()->assertSee('Module access');
        $this->assertGreaterThan(0, Permission::count());
    }
}
