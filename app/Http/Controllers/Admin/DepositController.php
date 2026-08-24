<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DepositStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Deposit;
use App\Services\AdminMetrics;
use App\Services\DepositService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class DepositController extends Controller
{
    public function __construct(private readonly AdminMetrics $metrics) {}

    public function index(Request $request): View
    {
        $request->validate(['range' => ['nullable', 'in:today,7d,30d,all']]);

        // KPI window (Today / 7 days / 30 days / All time) for an accurate
        // reading over a period. Default: all time (the historical totals).
        // The table list below is NOT windowed, it keeps its own search/status
        // filters; only the KPI band reacts to the range.
        $range = $request->input('range', 'all');
        [$from, $to] = match ($range) {
            'today' => [\Illuminate\Support\Carbon::now()->startOfDay(), \Illuminate\Support\Carbon::now()->endOfDay()],
            '7d' => [\Illuminate\Support\Carbon::now()->subDays(6)->startOfDay(), \Illuminate\Support\Carbon::now()->endOfDay()],
            '30d' => [\Illuminate\Support\Carbon::now()->subDays(29)->startOfDay(), \Illuminate\Support\Carbon::now()->endOfDay()],
            default => [null, null],
        };

        $deposits = $this->filteredQuery($request)
            ->with('user')
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.deposits.index', [
            'deposits' => $deposits,
            'range' => $range,
            // KPI band, all NGN figures are the native amount_ngn column
            // (deposits arrive in NGN); NEVER passed through toNgn(). Windowed
            // by the selected range.
            'kpiTotalDeposits' => $this->metrics->depositCount($from, $to),
            'kpiPendingCount' => $this->metrics->depositCountByStatus(DepositStatus::Pending, $from, $to),
            'kpiPendingNgn' => $this->metrics->depositSumNgnByStatus(DepositStatus::Pending, $from, $to),
            'kpiCompletedCount' => $this->metrics->depositCountByStatus(DepositStatus::Completed, $from, $to),
            'kpiCompletedNgn' => $this->metrics->depositSumNgnByStatus(DepositStatus::Completed, $from, $to),
            'kpiVolumeNgn' => $this->metrics->depositVolumeNgn($from, $to),
        ]);
    }

    /**
     * Manual verify/approve. Runs the SAME idempotent server-side verify the
     * webhook uses, and credits ONLY if the gateway genuinely confirms the
     * payment, never on the admin's say-so alone. Routes by rail: crypto
     * (NOWPayments) deposits re-verify via creditCrypto() by
     * provider_payment_id (that rail's own trust anchor, getPaymentStatus()),
     * every other deposit via confirm() (TransactPay's verifyOrder()). This
     * is the ONLY recovery path if a crypto IPN is ever missed, so it must
     * not assume the TransactPay rail.
     */
    public function verify(Deposit $deposit, DepositService $deposits): RedirectResponse
    {
        try {
            $result = $deposit->gateway === 'nowpayments'
                ? $deposits->creditCrypto((string) $deposit->provider_payment_id)
                : $deposits->confirm($deposit->gateway_reference);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Verification failed, could not reach the gateway. Try again.');
        }

        $status = $result?->status->value ?? 'unknown';

        return back()->with('status', "Verified with gateway, deposit is now: {$status}. (Credited only if the gateway confirmed payment.)");
    }

    /**
     * Manual bank-transfer approve, the ONLY place a manual deposit is
     * credited. Unlike verify() there is no gateway to re-check: the admin has
     * eyeballed the uploaded receipt and is the trust anchor. Idempotent via
     * DepositService::approveManual() (lock + re-check), so a double-click
     * credits once. Refuses any non-manual deposit, those must go through
     * verify()'s server-side gateway check instead.
     */
    public function approve(Request $request, Deposit $deposit, DepositService $deposits): RedirectResponse
    {
        abort_unless($deposit->isManual(), 404);

        // Status BEFORE approval, so the confirmation email only fires on the
        // real Pending -> Completed transition, never again on a re-approve of
        // an already-credited deposit.
        $wasCompleted = $deposit->status === DepositStatus::Completed;

        try {
            $result = $deposits->approveManual($deposit, $request->user());
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Could not approve this deposit. Please try again.');
        }

        AuditLog::record($request->user(), 'deposit.manual_approved', "Deposit #{$deposit->id} ({$deposit->gateway_reference})");

        if ($result->status === DepositStatus::Completed && ! $wasCompleted) {
            $this->emailDepositApproved($result);
        }

        return back()->with('status', "Deposit #{$deposit->id} approved and credited ({$result->status->value}).");
    }

    /**
     * Email the customer that their bank transfer was approved and the wallet
     * credited. After the response (SMTP is slow, and there's no queue worker
     * on shared hosting), and never lets a mail failure break the approval.
     */
    private function emailDepositApproved(Deposit $deposit): void
    {
        $email = $deposit->user?->email;
        if (! $email) {
            return;
        }

        dispatch(function () use ($email, $deposit) {
            try {
                \Illuminate\Support\Facades\Mail::to($email)->send(new \App\Mail\DepositApprovedMail($deposit));
            } catch (Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Deposit approval email failed', [
                    'deposit_id' => $deposit->id,
                    'message' => $e->getMessage(),
                ]);
            }
        })->afterResponse();
    }

    /** Reject a still-pending manual bank transfer (no money moves). */
    public function reject(Request $request, Deposit $deposit, DepositService $deposits): RedirectResponse
    {
        abort_unless($deposit->isManual(), 404);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $deposits->rejectManual($deposit, $request->user(), $validated['reason'] ?? null);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Could not reject this deposit. Please try again.');
        }

        AuditLog::record($request->user(), 'deposit.manual_rejected', "Deposit #{$deposit->id} ({$deposit->gateway_reference})");

        return back()->with('status', "Deposit #{$deposit->id} rejected.");
    }

    /**
     * Preview only, never mutates. Mirrors ServiceController::bulkConfirm():
     * shows the admin exactly what bulkApply() would do, computed by the
     * SAME selection-resolution query apply() will re-run.
     */
    public function bulkConfirm(Request $request): View
    {
        $validated = $this->validateBulkRequest($request);

        $affectedCount = $this->resolveSelection($request, $validated)->count();

        return view('admin.deposits.bulk-confirm', [
            'affectedCount' => $affectedCount,
            'selectMode' => $validated['select_mode'],
            // Carried forward verbatim as hidden fields on the confirm page's
            // form so apply() re-resolves the identical selection rather than
            // trusting a count/ID list that may be stale by the time it's
            // submitted, same pattern as ServiceController::bulkConfirm().
            'formFields' => $request->only(['select_mode', 'deposit_ids', 'search', 'status', 'stale']),
        ]);
    }

    /**
     * Re-validates and re-resolves the selection independently of
     * bulkConfirm(), never trusts a count or ID list computed earlier.
     * Hard delete via a single bulk DELETE (no per-row model events to fire,
     * unlike Services' bulk markup, so there's nothing a cursor/chunk loop
     * would buy here). Every apply writes one AuditLog row.
     */
    public function bulkApply(Request $request): RedirectResponse
    {
        $validated = $this->validateBulkRequest($request);

        $deletedCount = $this->resolveSelection($request, $validated)->delete();

        $summary = "{$deletedCount} pending deposit(s) deleted.";

        AuditLog::record($request->user(), 'deposit.bulk_deleted', $summary);

        return redirect()->route('admin.deposits.index')->with('status', $summary);
    }

    /**
     * @return array{select_mode: string, deposit_ids: ?array<int, int>}
     */
    private function validateBulkRequest(Request $request): array
    {
        return $request->validate([
            'select_mode' => ['required', Rule::in(['page', 'all_filtered'])],
            'deposit_ids' => ['required_if:select_mode,page', 'array'],
            'deposit_ids.*' => ['integer', 'exists:deposits,id'],
            'search' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
            'stale' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function resolveSelection(Request $request, array $validated): Builder
    {
        $query = $validated['select_mode'] === 'page'
            ? Deposit::query()->whereIn('id', $validated['deposit_ids'] ?? [])
            : $this->filteredQuery($request);

        // Belt and braces, applies unconditionally, regardless of
        // select_mode or which IDs were explicitly submitted. Only a Pending
        // deposit may EVER be deleted, a Pending row was never credited so it
        // has no transactions ledger row and never touched a wallet balance,
        // making its deletion a true no-op everywhere except the deposits
        // table. Any credited or terminal status (Completed / Refunded /
        // PartiallyPaid) or a never-credited-but-closed one (Failed / Expired)
        // is refused here in the QUERY, never only in what the view offers, so
        // a crafted request naming such an ID directly still cannot delete it.
        return $query->where('status', DepositStatus::Pending);
    }

    /**
     * The SAME filter logic index() uses, shared (not reimplemented) by the
     * "all filtered" bulk-selection path, via bulkConfirm()/bulkApply()'s
     * hidden form fields carrying the same search/status/stale names the
     * index page's GET filters use.
     */
    private function filteredQuery(Request $request): Builder
    {
        return Deposit::query()
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = $request->string('search');
                $q->where('gateway_reference', 'like', "%{$term}%")
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$term}%"));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            // Convenience pre-filter so an admin can isolate exactly the rows
            // bulk-delete would touch before selecting, NOT itself the
            // safety guard. resolveSelection() re-applies the identical
            // pending+30-day check unconditionally, so this filter being
            // absent, wrong, or bypassed changes nothing about what can
            // actually be deleted.
            ->when($request->boolean('stale'), fn ($q) => $q
                ->where('status', DepositStatus::Pending)
                ->where('created_at', '<=', now()->subDays(30)));
    }
}
