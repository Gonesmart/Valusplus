<?php

namespace App\Http\Controllers;

use App\Enums\DepositStatus;
use App\Models\Deposit;
use App\Models\Setting;
use App\Services\DepositService;
use App\Services\PricingCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Manual bank-transfer funding: the customer sees the admin-set account,
 * transfers, uploads a receipt, then chats support. Nothing is credited here,
 * an admin reviews and approves (Admin\DepositController). The account details
 * come from admin-editable Settings and are shown to the customer only, never
 * a provider/gateway name.
 */
class ManualDepositController extends Controller
{
    public function __construct(
        private readonly DepositService $deposits,
        private readonly PricingCalculator $pricing,
    ) {}

    /** Amount form, the entry point into the manual rail. */
    public function create(): View
    {
        return view('wallet.manual.create', [
            'rate' => $this->pricing->effectiveUsdNgnRate(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'amount_ngn' => ['required', 'numeric', 'min:100', 'max:10000000'],
        ]);

        $deposit = $this->deposits->initiateManual($request->user(), (float) $validated['amount_ngn']);

        return redirect()->route('wallet.manual.show', $deposit);
    }

    /** Transfer instructions: bank account, amount, receipt upload, support. */
    public function show(Request $request, Deposit $deposit): View|RedirectResponse
    {
        abort_unless($deposit->user_id === $request->user()->id, 403);
        abort_unless($deposit->isManual(), 404);

        if ($deposit->status === DepositStatus::Completed) {
            return redirect()->route('wallet.index')->with('status', 'Your wallet has been credited. Thank you!');
        }

        return view('wallet.manual.show', [
            'deposit' => $deposit,
            'bankName' => Setting::get('manual_bank_name', ''),
            'accountNumber' => Setting::get('manual_account_number', ''),
            'accountName' => Setting::get('manual_account_name', ''),
            'instructions' => Setting::get('manual_deposit_instructions', ''),
            'supportUrl' => config('support.telegram'),
        ]);
    }

    public function uploadReceipt(Request $request, Deposit $deposit): RedirectResponse
    {
        abort_unless($deposit->user_id === $request->user()->id, 403);
        abort_unless($deposit->isManual(), 404);

        // A credited/closed deposit takes no further uploads.
        abort_unless($deposit->status === DepositStatus::Pending, 403);

        $request->validate([
            'receipt' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        try {
            $this->deposits->attachManualReceipt($deposit, $request->file('receipt'));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'We could not upload your receipt. Please try again.');
        }

        return back()->with('status', 'Receipt uploaded. Tap "Chat support" so we can confirm and credit your wallet.');
    }

    /**
     * Stream the receipt back to its owner or an admin. Private disk, never a
     * public URL, so it never appears in page source, search, or logs.
     */
    public function receipt(Request $request, Deposit $deposit): StreamedResponse
    {
        abort_unless(
            $deposit->user_id === $request->user()->id || $request->user()->isAdmin(),
            403,
        );
        abort_unless($deposit->hasReceipt() && Storage::disk('local')->exists($deposit->receipt_path), 404);

        return Storage::disk('local')->response($deposit->receipt_path);
    }
}
