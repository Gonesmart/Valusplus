<?php

namespace App\Services\Marketplace;

use App\Enums\VendorApplicationStatus;
use App\Enums\VendorStatus;
use App\Enums\VendorTier;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorApplication;
use Illuminate\Support\Facades\DB;

/**
 * Vendor onboarding (MASTER §3-4). Approval is the ONLY path to a vendors row,
 * and it is always an explicit admin action, never automatic. Kept in a service
 * so the "approve -> create vendor -> grant access" transition is atomic and
 * auditable, and reused by both the admin controller and tests.
 */
class VendorService
{
    /**
     * Approve an application: create the vendor (if not already), mark the
     * application approved, and audit it. Idempotent, a second approve returns
     * the existing vendor rather than creating a duplicate.
     */
    public function approve(VendorApplication $application, User $admin): Vendor
    {
        return DB::transaction(function () use ($application, $admin) {
            $locked = VendorApplication::query()->lockForUpdate()->findOrFail($application->id);

            $vendor = Vendor::query()->firstOrCreate(
                ['user_id' => $locked->user_id],
                [
                    'display_name' => $locked->display_name,
                    'status' => VendorStatus::Active,
                    'tier' => VendorTier::Tier1,
                    'approved_by' => $admin->id,
                    'approved_at' => now(),
                ],
            );

            $locked->update([
                'status' => VendorApplicationStatus::Approved,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            AuditLog::record($admin, 'vendor.approved', "user #{$locked->user_id} ({$locked->display_name})");

            return $vendor;
        });
    }

    /**
     * Recompute a vendor's qualifying sales + tier from their RELEASED orders
     * (MASTER §15: tier is derived from auditable, cleared sales, never a
     * hand-set column). Called inside the release/refund transactions after an
     * order's terminal state changes. `qualifying_sales_ngn` is a cache of the
     * released gross; the tier follows from it.
     */
    public function recomputeStanding(Vendor $vendor): Vendor
    {
        $qualifying = (float) $vendor->orders()
            ->where('status', \App\Enums\MarketOrderStatus::Released->value)
            ->sum('amount_ngn');

        $vendor->forceFill([
            'qualifying_sales_ngn' => $qualifying,
            'tier' => VendorTier::forQualifyingSalesNgn($qualifying),
        ])->save();

        return $vendor;
    }

    public function reject(VendorApplication $application, User $admin, ?string $notes = null): VendorApplication
    {
        $application->update([
            'status' => VendorApplicationStatus::Rejected,
            'admin_notes' => $notes,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ]);

        AuditLog::record($admin, 'vendor.rejected', "application #{$application->id}");

        return $application;
    }
}
