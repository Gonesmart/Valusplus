<?php

namespace App\Services\Marketplace;

use App\Enums\PayoutStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorPayout;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Vendor payouts (MASTER §16). Vendor money is NGN-canonical. A vendor requests
 * a payout of their available (released) earnings; the request reserves that
 * amount immediately (available is computed as released minus requested + paid),
 * so it can't be requested twice. Settlement is out-of-band, an admin marks it
 * Paid after transferring, or Rejects it (the amount returns to available). We
 * never auto-pay; there is no automated NGN rail here.
 */
class PayoutService
{
    /**
     * Vendor requests a payout. Amount must be positive and within their
     * available balance. The vendor row is locked so two concurrent requests
     * can't both pass the balance check.
     */
    public function request(Vendor $vendor, float $amountNgn, string $destination): VendorPayout
    {
        if ($amountNgn <= 0) {
            throw new InvalidArgumentException('Enter a payout amount greater than zero.');
        }

        return DB::transaction(function () use ($vendor, $amountNgn, $destination) {
            $locked = Vendor::query()->lockForUpdate()->findOrFail($vendor->id);

            $available = $locked->availableEarningsNgn();

            if ($amountNgn > $available + 0.001) {
                throw new RuntimeException('Amount exceeds your available balance.');
            }

            return VendorPayout::create([
                'vendor_id' => $locked->id,
                'amount_ngn' => round($amountNgn, 2),
                'status' => PayoutStatus::Requested,
                'destination' => $destination,
            ]);
        });
    }

    /** Admin marks a requested payout as settled. Idempotent on status. */
    public function markPaid(VendorPayout $payout, User $admin, ?string $notes = null): VendorPayout
    {
        return DB::transaction(function () use ($payout, $admin, $notes) {
            $locked = VendorPayout::query()->lockForUpdate()->findOrFail($payout->id);

            if ($locked->status !== PayoutStatus::Requested) {
                throw new RuntimeException('This payout is no longer pending.');
            }

            $locked->update([
                'status' => PayoutStatus::Paid,
                'admin_notes' => $notes,
                'processed_by' => $admin->id,
                'processed_at' => now(),
            ]);

            AuditLog::record($admin, 'marketplace.payout.paid', "payout #{$locked->id}, ₦{$locked->amount_ngn}");

            return $locked;
        });
    }

    /** Admin rejects a requested payout; the reserved amount returns to available. */
    public function reject(VendorPayout $payout, User $admin, ?string $notes = null): VendorPayout
    {
        return DB::transaction(function () use ($payout, $admin, $notes) {
            $locked = VendorPayout::query()->lockForUpdate()->findOrFail($payout->id);

            if ($locked->status !== PayoutStatus::Requested) {
                throw new RuntimeException('This payout is no longer pending.');
            }

            $locked->update([
                'status' => PayoutStatus::Rejected,
                'admin_notes' => $notes,
                'processed_by' => $admin->id,
                'processed_at' => now(),
            ]);

            AuditLog::record($admin, 'marketplace.payout.rejected', "payout #{$locked->id}");

            return $locked;
        });
    }
}
