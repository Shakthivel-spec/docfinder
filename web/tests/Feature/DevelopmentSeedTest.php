<?php

namespace Tests\Feature;

use App\Models\Hospital;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DevelopmentSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dev_seed_creates_a_demo_hospital_its_admin_and_assigns_every_doctor(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $hospital = Hospital::where('slug', 'doctorapp-clinic')->firstOrFail();
        $admin = User::where('email', 'hospital@doctorapp.test')->firstOrFail();
        $this->assertSame($hospital->id, $admin->hospital_id);
        $this->assertFalse($admin->is_super_admin);
        $this->assertSame('hospital-admin', $admin->adminRole->key);
        $this->assertTrue($admin->hasPermission('doctors.create'));
        $this->assertFalse($admin->hasPermission('settings.view'));
        $this->assertNull(User::where('email', 'admin@doctorapp.test')->value('hospital_id'), 'the super admin belongs to no hospital');
        $this->assertSame(4, User::where('role', 'doctor')->where('hospital_id', $hospital->id)->count());

        // Running it again changes nothing.
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->assertSame(1, Hospital::count());
    }
}
