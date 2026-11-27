<?php

namespace Tests\Feature\Web;

use App\Models\Specialty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Add / edit forms open in a pop-up: XHR gets a fragment, JSON errors on 422, {"redirect"} on success. */
class AdminModalFormsTest extends TestCase
{
    use RefreshDatabase;

    private const XHR = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html'];

    private const JSON_XHR = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    public function test_forms_are_returned_as_a_fragment_for_xhr_and_as_a_full_page_otherwise(): void
    {
        $admin = $this->admin();
        $doctor = $this->doctor();
        $patient = $this->patient();
        $specialty = Specialty::create(['name' => 'Test Specialty', 'slug' => 'test-specialty', 'status' => 'active']);

        $urls = [
            route('admin.doctors.create'), route('admin.doctors.edit', $doctor),
            route('admin.patients.create'), route('admin.patients.edit', $patient),
            route('admin.specialties.create'), route('admin.specialties.edit', $specialty),
            route('admin.admins.create'),
        ];

        foreach ($urls as $url) {
            $fragment = $this->actingAs($admin)->get($url, self::XHR)->assertOk();
            $fragment->assertSee('data-modal-content', false)->assertSee('data-modal-close', false);
            $this->assertStringNotContainsString('<html', $fragment->getContent(), $url);
            $this->assertStringNotContainsString('page-title', $fragment->getContent(), $url);

            $this->actingAs($admin)->get($url)->assertOk()->assertSee('<html', false)->assertDontSee('data-modal-content', false);
        }
    }

    public function test_validation_errors_come_back_as_json_for_the_pop_up(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.patients.store'), [], self::JSON_XHR)
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'email']);
        $this->actingAs($admin)->post(route('admin.doctors.store'), ['name' => 'x'], self::JSON_XHR)
            ->assertStatus(422)->assertJsonValidationErrors(['email', 'specialty_id']);
    }

    public function test_a_successful_save_answers_with_a_redirect_instead_of_following_it_and_keeps_the_flash_message(): void
    {
        $admin = $this->admin();

        $res = $this->actingAs($admin)->post(route('admin.specialties.store'), [
            'name' => 'Cardiology Test', 'status' => 'active',
        ], self::JSON_XHR)->assertOk();

        $this->assertNotEmpty($res->json('redirect'));
        $this->assertDatabaseHas('specialties', ['name' => 'Cardiology Test']);
        // The flash message is still in the session for the page the browser loads next.
        $this->actingAs($admin)->get(route('admin.specialties.index'))->assertSee('Cardiology Test');
    }

    public function test_normal_form_posts_still_redirect_as_before(): void
    {
        $this->actingAs($this->admin())->post(route('admin.specialties.store'), ['name' => 'Plain Post', 'status' => 'active'])
            ->assertRedirect();
    }

    public function test_the_index_pages_open_forms_in_the_pop_up(): void
    {
        $admin = $this->admin();
        foreach (['admin.doctors.index', 'admin.patients.index', 'admin.specialties.index', 'admin.admins.index'] as $route) {
            $this->actingAs($admin)->get(route($route))->assertOk()->assertSee('data-modal', false);
        }
    }

    public function test_a_non_admin_cannot_open_the_forms_even_through_xhr(): void
    {
        $this->actingAs($this->patient())->get(route('admin.doctors.create'), self::XHR)->assertForbidden();
    }
}
