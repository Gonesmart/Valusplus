<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\VendorApplicationStatus;
use App\Mail\VendorApprovedMail;
use App\Mail\VendorRejectedMail;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Marketplace vendor onboarding (MASTER §3-4): applying, the manual admin
 * approval that is the ONLY path to seller access, the rights attestation, and
 * vendor authorization scoping.
 */
class MarketplaceVendorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.feature_enabled' => true]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    private function applicationPayload(array $overrides = []): array
    {
        return array_merge([
            'display_name' => 'Acme Digital',
            'product_type' => 'VPN accounts',
            'description' => 'Reselling VPN subscriptions I am authorised to resell.',
            'rights_attested' => '1',
        ], $overrides);
    }

    public function test_a_user_can_apply_to_become_a_vendor(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('vendor.apply.store'), $this->applicationPayload())
            ->assertRedirect(route('vendor.apply'));

        $app = VendorApplication::first();
        $this->assertNotNull($app);
        $this->assertSame(VendorApplicationStatus::Pending, $app->status);
        $this->assertTrue($app->rights_attested);
        // Applying does NOT grant vendor access.
        $this->assertFalse($user->fresh()->isVendor());
    }

    public function test_application_requires_the_rights_attestation(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('vendor.apply.store'), $this->applicationPayload(['rights_attested' => '0']))
            ->assertSessionHasErrors('rights_attested');

        $this->assertSame(0, VendorApplication::count());
    }

    public function test_a_duplicate_pending_application_is_blocked(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('vendor.apply.store'), $this->applicationPayload());
        $this->actingAs($user)->post(route('vendor.apply.store'), $this->applicationPayload());

        $this->assertSame(1, VendorApplication::where('user_id', $user->id)->count());
    }

    public function test_admin_approval_creates_a_vendor_and_grants_access(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $app = VendorApplication::create([
            'user_id' => $user->id, 'display_name' => 'Acme', 'product_type' => 'VPN',
            'description' => 'x', 'rights_attested' => true, 'status' => 'pending',
        ]);

        $this->actingAs($this->admin())->post(route('admin.vendors.approve', $app))->assertRedirect();

        $this->assertSame(VendorApplicationStatus::Approved, $app->fresh()->status);
        $this->assertTrue($user->fresh()->isVendor());
        $this->assertSame(1, Vendor::where('user_id', $user->id)->count());
        Mail::assertSent(VendorApprovedMail::class, fn ($m) => $m->hasTo($user->email));

        // The newly-approved vendor can reach the vendor dashboard.
        $this->actingAs($user->fresh())->get(route('vendor.dashboard'))->assertOk();
    }

    public function test_rejection_leaves_the_user_a_normal_user(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $app = VendorApplication::create([
            'user_id' => $user->id, 'display_name' => 'Acme', 'product_type' => 'VPN',
            'description' => 'x', 'rights_attested' => true, 'status' => 'pending',
        ]);

        $this->actingAs($this->admin())->post(route('admin.vendors.reject', $app), ['admin_notes' => 'insufficient info'])
            ->assertRedirect();

        $this->assertSame(VendorApplicationStatus::Rejected, $app->fresh()->status);
        $this->assertFalse($user->fresh()->isVendor());
        Mail::assertSent(VendorRejectedMail::class, fn ($m) => $m->hasTo($user->email));
    }

    public function test_reviewing_an_already_reviewed_application_does_not_email_again(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $app = VendorApplication::create([
            'user_id' => $user->id, 'display_name' => 'Acme', 'product_type' => 'VPN',
            'description' => 'x', 'rights_attested' => true, 'status' => VendorApplicationStatus::Approved,
        ]);

        // Already reviewed: the controller's isPending() guard blocks a second
        // decision, so no decision email is queued.
        $this->actingAs($this->admin())->post(route('admin.vendors.reject', $app), ['admin_notes' => 'x'])->assertRedirect();

        Mail::assertNotSent(VendorRejectedMail::class);
    }

    public function test_a_non_vendor_cannot_reach_the_vendor_dashboard(): void
    {
        $this->actingAs(User::factory()->create())->get(route('vendor.dashboard'))->assertForbidden();
    }

    public function test_vendor_area_is_hidden_when_the_marketplace_is_off(): void
    {
        config(['marketplace.feature_enabled' => false]);

        $this->actingAs(User::factory()->create())->get(route('vendor.apply'))->assertNotFound();
    }

    public function test_approve_is_idempotent(): void
    {
        $user = User::factory()->create();
        $app = VendorApplication::create([
            'user_id' => $user->id, 'display_name' => 'Acme', 'product_type' => 'VPN',
            'description' => 'x', 'rights_attested' => true, 'status' => 'pending',
        ]);

        $this->actingAs($this->admin())->post(route('admin.vendors.approve', $app));
        // A second approve is rejected (already reviewed) and never duplicates.
        $this->actingAs($this->admin())->post(route('admin.vendors.approve', $app));

        $this->assertSame(1, Vendor::where('user_id', $user->id)->count());
    }
}
