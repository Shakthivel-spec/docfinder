<?php

namespace Tests\Feature\Web;

use App\Models\SupportRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Privacy Policy, Terms and the account-deletion page that Google Play asks for, plus the in-app deletion request. */
class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_three_pages_are_public_and_carry_no_draft_banner(): void
    {
        foreach (['privacy' => 'Privacy Policy', 'terms' => 'Terms and Conditions', 'delete-account' => 'Delete your'] as $path => $heading) {
            $this->get('/'.$path)->assertOk()->assertSee($heading)->assertSee(config('app.name'))
                ->assertDontSee('Draft for legal review')->assertSee('Last updated');
        }
    }

    public function test_the_policy_describes_the_real_data_and_providers(): void
    {
        $page = $this->get('/privacy')->assertOk();
        foreach (['PhonePe', 'Agora', 'Firebase', 'not recorded</strong>', 'Delete my account', 'Camera, microphone and photos'] as $needle) {
            $page->assertSee($needle, false);
        }
    }

    public function test_company_contact_and_grievance_details_appear_only_when_configured(): void
    {
        config(['doctorapp.contact.email' => null, 'doctorapp.contact.phone' => null, 'doctorapp.contact.address' => null,
            'doctorapp.legal.company' => null, 'doctorapp.legal.grievance_name' => null, 'doctorapp.legal.grievance_email' => null]);
        $this->get('/privacy')->assertOk()->assertDontSee('mailto:')->assertDontSee('Grievance Officer');

        config(['doctorapp.contact.email' => 'help@engaldoctor.com', 'doctorapp.legal.company' => 'Engal Doctor Pvt Ltd',
            'doctorapp.legal.grievance_name' => 'A. Officer', 'doctorapp.legal.grievance_email' => 'grievance@engaldoctor.com',
            'doctorapp.legal.jurisdiction' => 'Chennai, India']);
        $this->get('/privacy')->assertOk()->assertSee('help@engaldoctor.com')->assertSee('Engal Doctor Pvt Ltd')
            ->assertSee('Grievance Officer')->assertSee('grievance@engaldoctor.com');
        $this->get('/terms')->assertOk()->assertSee('Chennai, India')->assertSee('Engal Doctor Pvt Ltd');
        $this->get('/delete-account')->assertOk()->assertSee('mailto:help@engaldoctor.com', false);
    }

    public function test_the_public_footer_never_exposes_the_mail_sender_as_a_contact_address(): void
    {
        config(['mail.from.address' => 'smtp-sender@example.org', 'doctorapp.contact.email' => null]);
        $this->get('/')->assertOk()->assertDontSee('smtp-sender@example.org')
            ->assertSee(route('privacy'), false)->assertSee(route('terms'), false)->assertSee(route('delete-account'), false);
    }

    public function test_a_patient_can_ask_for_account_deletion_from_the_app_without_any_appointment(): void
    {
        $this->assertArrayHasKey('account_deletion', SupportRequest::CATEGORIES);
        $patient = $this->patient();
        Sanctum::actingAs($patient);

        $this->postJson('/api/v1/support/requests', ['category' => 'account_deletion', 'message' => 'Please delete my account.'])
            ->assertCreated()->assertJsonPath('data.category.value', 'account_deletion')->assertJsonPath('data.status.value', 'open');
        $this->assertSame(1, SupportRequest::where('requester_id', $patient->id)->where('category', 'account_deletion')->count());
    }
}
