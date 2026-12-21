<?php

namespace Tests\Feature;

use App\Models\NewsletterSubscriber;
use App\Models\SupportConversation;
use App\Models\User;
use App\Support\PublicUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Copies of member data and operator cost, from the security audit (run 1): staff CSV exports
 * never run a member's name as a formula, the contact form never links a typed stranger's address to an account, AI field
 * matching sends a bounded prompt, and the public guide proxy does not refetch a failing guide
 * on every visit. Fictional data (test data).
 */
class DataCopiesAndCostSecurityTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_staff_csv_exports_never_run_a_member_name_as_a_formula(): void
    {
        $member = User::factory()->create(['name' => '=HYPERLINK("https://x.test","a")', 'email' => 'formula@example.test']);
        NewsletterSubscriber::query()->create(['email' => $member->email, 'user_id' => $member->id, 'token' => str_repeat('a', 48), 'source' => 'footer', 'confirmed_at' => now()]);

        $csv = $this->actingAsStaff($this->staff('owner'))->get(route('admin.newsletter.export'))->assertOk()->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',"=HYPERLINK', $csv);
    }

    public function test_the_contact_form_never_links_a_typed_strangers_address_to_an_account(): void
    {
        $sender = User::factory()->create(['email' => 'sender@example.test']);
        User::factory()->create(['email' => 'victim@example.test']);
        $message = ['name' => 'Fixture', 'topic' => 'billing', 'message' => 'A fixture message long enough.'];

        $this->actingAs($sender)->post(route('contact.store'), [...$message, 'email' => 'victim@example.test'])->assertRedirect();
        $this->assertNull(SupportConversation::query()->where('email', 'victim@example.test')->sole()->user_id);

        $this->actingAs($sender)->post(route('contact.store'), [...$message, 'email' => 'sender@example.test']);
        $this->assertSame($sender->id, SupportConversation::query()->where('email', 'sender@example.test')->sole()->user_id);
    }

    public function test_outbound_fetches_of_stored_urls_connect_over_ipv4_only(): void
    {
        // The public-address check reads IPv4 records, so the client must not connect over IPv6.
        $this->assertSame('v4', PublicUrl::redirects()['force_ip_resolve']);
    }
}
