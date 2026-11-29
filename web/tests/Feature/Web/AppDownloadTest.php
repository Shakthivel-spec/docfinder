<?php

namespace Tests\Feature\Web;

use App\Services\AppRelease;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppDownloadTest extends TestCase
{
    use RefreshDatabase;

    private function publish(array $over = []): void
    {
        app(AppRelease::class)->save($over + [
            'download_enabled' => true, 'apk_url' => 'https://downloads.doctorapp-example.com/DoctorAround-1.2.0.apk', 'play_store_url' => '',
            'version' => '1.2.0', 'min_android' => 'Android 8.0 (API 26) or newer', 'size_mb' => 48.5, 'released_on' => '2026-11-09',
            'release_notes' => "Secure payments\nChat with your doctor", 'sha256' => str_repeat('a', 64),
        ]);
    }

    public function test_before_anything_is_published_the_page_says_so_and_offers_no_link(): void
    {
        $this->get('/download')->assertOk()->assertSee('being prepared for release')->assertDontSee('Download APK');
        $this->get('/download/apk')->assertRedirect('/download');
    }

    public function test_a_published_apk_shows_version_size_requirements_notes_and_instructions(): void
    {
        $this->publish();

        $this->get('/download')->assertOk()
            ->assertSee('Download APK')->assertSee('1.2.0')->assertSee('48.5 MB')->assertSee('Android 8.0 (API 26) or newer')->assertSee('9 November 2026')
            ->assertSee('Secure payments')->assertSee('How to install the APK')->assertSee('SHA-256')
            ->assertDontSee('Get it on Google Play');
    }

    public function test_the_apk_button_uses_a_stable_internal_address_that_redirects_to_the_https_url(): void
    {
        $this->publish();

        $html = $this->get('/download')->getContent();
        $this->assertStringContainsString(route('download.apk'), $html);
        $this->assertStringNotContainsString('downloads.doctorapp-example.com', $html, 'the real URL is not printed on the page');
        $this->get('/download/apk')->assertRedirect('https://downloads.doctorapp-example.com/DoctorAround-1.2.0.apk');
    }

    public function test_adding_a_play_store_link_later_leads_with_play_and_keeps_the_apk(): void
    {
        $this->publish(['play_store_url' => 'https://play.google.com/store/apps/details?id=com.doctorapp.mobile']);

        $this->get('/download')->assertOk()->assertSee('Get it on Google Play')->assertSee('Download APK')
            ->assertSee('https://play.google.com/store/apps/details?id=com.doctorapp.mobile', false);
    }

    public function test_turning_downloads_off_hides_every_link(): void
    {
        $this->publish(['download_enabled' => false, 'play_store_url' => 'https://play.google.com/store/apps/details?id=x']);

        $this->get('/download')->assertDontSee('Download APK')->assertDontSee('Google Play')->assertSee('being prepared');
        $this->get('/download/apk')->assertRedirect('/download');
    }

    public function test_unsafe_addresses_are_never_offered(): void
    {
        foreach (['http://downloads.example-site.com/a.apk', 'https://127.0.0.1/a.apk', 'https://192.168.1.20/a.apk', 'https://localhost/a.apk', 'https://intranet/a.apk',
            'https://user:pw@downloads.example-site.com/a.apk', 'https://my-pc.local/a.apk', 'ftp://x.com/a.apk', 'C:\\builds\\DoctorAround.apk', '/var/www/DoctorAround/public/a.apk'] as $bad) {
            $this->publish(['apk_url' => $bad]);
            $this->assertFalse(app(AppRelease::class)->apkAvailable(), "{$bad} must be refused");
            $this->get('/download')->assertDontSee('Download APK');
        }
    }

    public function test_the_super_admin_edits_the_page_and_invalid_input_is_rejected(): void
    {
        $this->seed(PlatformSeeder::class);
        $this->actingAs($this->admin());

        $this->get('/admin/app-release')->assertOk()->assertSee('APK download URL');
        $this->put('/admin/app-release', ['download_enabled' => '1', 'apk_url' => 'http://insecure.example-site.com/a.apk', 'version' => '1.0.0'])->assertSessionHasErrors('apk_url');
        $this->put('/admin/app-release', ['download_enabled' => '1', 'apk_url' => 'https://192.168.0.5/a.apk', 'version' => '1.0.0'])->assertSessionHasErrors('apk_url');
        $this->put('/admin/app-release', ['download_enabled' => '1', 'version' => '1.0.0'])->assertSessionHasErrors('apk_url');
        $this->put('/admin/app-release', ['download_enabled' => '1', 'apk_url' => 'https://downloads.doctorapp-example.com/a.apk'])->assertSessionHasErrors('version');

        $this->put('/admin/app-release', [
            'download_enabled' => '1', 'apk_url' => 'https://downloads.doctorapp-example.com/DoctorAround.apk', 'version' => '2.0.0',
            'size_mb' => '51.2', 'min_android' => 'Android 9', 'release_notes' => 'First public release',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(app(AppRelease::class)->apkAvailable());
        $this->get('/download')->assertSee('2.0.0')->assertSee('First public release');
        $this->assertDatabaseHas('audit_logs', ['action' => 'app_release.updated']);
    }

    public function test_hospital_admins_cannot_change_the_download_page(): void
    {
        $this->seed(PlatformSeeder::class);
        $h = \App\Models\Hospital::create(['name' => 'H', 'slug' => 'h', 'status' => 'active', 'subscription_status' => 'active']);
        $ha = $this->admin(false);
        $ha->forceFill(['hospital_id' => $h->id])->save();

        $this->actingAs($ha)->get('/admin/app-release')->assertForbidden();
        $this->put('/admin/app-release', ['download_enabled' => '1', 'apk_url' => 'https://downloads.doctorapp-example.com/a.apk', 'version' => '1'])->assertForbidden();
    }

    public function test_the_landing_page_install_button_points_to_the_download_page(): void
    {
        $this->get('/')->assertOk()->assertDontSee(route('download'), false);

        $this->publish();
        $this->get('/')->assertOk()->assertSee(route('download'), false);
    }
}
