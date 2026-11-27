<?php

namespace Tests\Feature\Web;

use App\Models\AdminRole;
use App\Models\Hospital;
use App\Models\User;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Developer information stays with the platform administrator; everyone else gets plain, friendly screens. */
class EndUserSeparationTest extends TestCase
{
    use RefreshDatabase;

    private const DEVELOPER_WORDS = ['Agora', 'FCM', 'webhook', 'Webhook', 'stack trace', 'Stack trace', 'APP_DEBUG', 'HTTP 500', 'SQLSTATE', 'Exception', 'queue', 'migration', 'PHONEPE_', 'FCM_CREDENTIALS'];

    private User $hospitalAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformSeeder::class);
        $h = Hospital::create(['name' => 'H', 'slug' => 'h', 'status' => 'active', 'subscription_status' => 'active']);
        $this->hospitalAdmin = $this->admin(false);
        $this->hospitalAdmin->forceFill(['hospital_id' => $h->id, 'admin_role_id' => AdminRole::where('key', 'hospital-admin')->value('id')])->save();
    }

    public function test_hospital_admin_screens_contain_no_developer_wording(): void
    {
        $this->actingAs($this->hospitalAdmin);

        foreach (['/admin', '/admin/appointments', '/admin/doctors', '/admin/patients', '/admin/payments', '/admin/reports', '/admin/inbox', '/admin/hospital', '/admin/admins'] as $url) {
            $html = strip_tags($this->get($url)->assertOk()->getContent());
            foreach (self::DEVELOPER_WORDS as $word) {
                $this->assertStringNotContainsString($word, $html, "{$url} must not show '{$word}' to a hospital admin");
            }
        }
    }

    public function test_the_integration_banner_and_developer_tools_are_for_the_platform_admin_only(): void
    {
        config(['doctorapp.video.agora.app_id' => null, 'doctorapp.video.agora.app_certificate' => null]);

        $this->actingAs($this->hospitalAdmin)->get('/admin')->assertDontSee('Video provider is not configured');
        foreach (['/admin/developer', '/admin/notifications', '/admin/settings', '/admin/app-release'] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin())->get('/admin')->assertSee('Video provider is not configured');
    }

    public function test_the_hospital_admin_menu_has_no_platform_or_developer_entries(): void
    {
        $html = $this->actingAs($this->hospitalAdmin)->get('/admin')->getContent();

        foreach (['/admin/developer', '/admin/hospitals', '/admin/roles', '/admin/plans', '/admin/app-release', '/admin/notifications"', '/admin/settings'] as $href) {
            $this->assertStringNotContainsString($href, $html, "{$href} must not be linked for a hospital admin");
        }
        $this->assertStringContainsString('/admin/appointments', $html);
    }

    public function test_an_unexpected_web_failure_shows_a_plain_page_without_the_exception(): void
    {
        config(['app.debug' => false]);
        Route::middleware(['web', 'auth'])->get('admin/_boom', fn () => throw new \RuntimeException('SQLSTATE[HY000] secret detail at C:\\laragon\\www\\x.php'));

        $res = $this->actingAs($this->hospitalAdmin)->get('/admin/_boom')->assertStatus(500);

        $res->assertSee('Something went wrong')->assertDontSee('SQLSTATE')->assertDontSee('secret detail')->assertDontSee('laragon')->assertDontSee('RuntimeException');
        $this->assertDatabaseHas('system_errors', ['channel' => 'web', 'path' => '/admin/_boom']);
    }

    public function test_the_public_pages_never_show_developer_wording(): void
    {
        foreach (['/', '/doctors', '/download'] as $url) {
            $html = strip_tags($this->get($url)->assertOk()->getContent());
            foreach (['Agora', 'FCM', 'APP_DEBUG', 'SQLSTATE', 'Exception', 'Stack trace'] as $word) {
                $this->assertStringNotContainsString($word, $html, "{$url} must not show '{$word}'");
            }
        }
    }
}
