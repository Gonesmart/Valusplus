<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Enums\VendorTier;
use App\Mail\ProductApprovedMail;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin-editable transactional email templates: mailables render the saved
 * subject/body (or the shipped default), placeholders are substituted, and the
 * admin can edit + reset each one.
 */
class EmailTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private function product(): MarketplaceProduct
    {
        $user = User::factory()->create();
        $vendor = Vendor::create([
            'user_id' => $user->id, 'display_name' => 'Acme', 'status' => VendorStatus::Active,
            'tier' => VendorTier::Tier1, 'approved_at' => now(),
        ]);
        $category = MarketplaceCategory::firstOrCreate(['slug' => 'vpn'], ['name' => 'VPN', 'is_active' => true]);

        return MarketplaceProduct::create([
            'vendor_id' => $vendor->id, 'category_id' => $category->id,
            'name' => 'Premium VPN', 'slug' => 'premium-vpn-'.uniqid(),
            'description' => 'A VPN', 'price_ngn' => 5000, 'status' => ProductStatus::Active,
        ]);
    }

    public function test_default_content_is_used_when_not_overridden(): void
    {
        $mail = new ProductApprovedMail($this->product());

        $mail->assertHasSubject('Your product is approved · Premium VPN');
        $mail->assertSeeInHtml('Premium VPN');
        $mail->assertSeeInHtml('Acme'); // {{ name }} = vendor display name
    }

    public function test_admin_override_changes_subject_and_body_with_placeholders(): void
    {
        Setting::set('email_product_approved_subject', 'LIVE: {{ product_name }}');
        Setting::set('email_product_approved_body', 'Hi {{ name }}, your listing is live!');

        $mail = new ProductApprovedMail($this->product());

        $mail->assertHasSubject('LIVE: Premium VPN');
        $mail->assertSeeInHtml('Hi Acme, your listing is live!');
    }

    public function test_admin_can_edit_and_reset_a_template(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);

        $this->actingAs($admin)->put(route('admin.emails.update', 'product_rejected'), [
            'subject' => 'About {{ product_name }}', 'body' => 'Sorry {{ name }}: {{ reason }}',
        ])->assertRedirect();

        $this->assertSame('About {{ product_name }}', Setting::get('email_product_rejected_subject'));

        $this->actingAs($admin)->post(route('admin.emails.reset', 'product_rejected'))->assertRedirect();
        $this->assertSame('', (string) Setting::get('email_product_rejected_subject'));
    }

    public function test_unknown_template_key_is_404(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);

        $this->actingAs($admin)->put(route('admin.emails.update', 'nope'), [
            'subject' => 'x', 'body' => 'y',
        ])->assertNotFound();
    }

    public function test_password_reset_email_uses_the_editable_template(): void
    {
        Setting::set('email_password_reset_subject', 'Reset now for {{ app_name }}');
        $user = User::factory()->create(['name' => 'Jane']);

        $mail = (new ResetPassword('tok123'))->toMail($user);

        $this->assertStringContainsString('Reset now for', $mail->subject);
        $this->assertSame('emails.template', $mail->view);
        $this->assertStringContainsString('Jane', $mail->viewData['body']);
    }
}
