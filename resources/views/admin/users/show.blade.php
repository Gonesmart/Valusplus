<x-layouts.admin title="User">
    <a href="{{ route('admin.users.index') }}" class="mb-4 inline-block text-sm text-slate-500 hover:text-slate-700">&larr; Back to Users</a>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <!-- Profile + balance + adjust -->
        <div class="space-y-6 lg:col-span-1">
            <div class="card">
                <div class="flex items-center gap-3">
                    <span class="flex h-12 w-12 items-center justify-center rounded-full text-lg font-semibold text-white" style="background-color: var(--zone-primary);">
                        {{ strtoupper(substr($user->name, 0, 1)) }}
                    </span>
                    <div class="min-w-0">
                        <p class="truncate font-semibold text-slate-900">{{ $user->name }}</p>
                        <p class="truncate text-sm text-slate-500">{{ $user->email }}</p>
                    </div>
                </div>
                <dl class="mt-4 space-y-2 border-t border-slate-100 pt-4 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Role</dt><dd class="font-medium text-slate-800">{{ ucfirst($user->role->value) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Status</dt><dd class="font-medium text-slate-800">{{ ucfirst($user->status->value) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Joined</dt><dd class="font-medium text-slate-800">{{ $user->created_at->format('M j, Y') }}</dd></div>
                </dl>
                <div class="mt-4 rounded-[var(--radius-control)] p-4" style="background-color: var(--zone-primary);">
                    <p class="text-xs text-white/70">Wallet balance</p>
                    <p class="mt-0.5 text-2xl font-bold text-white">{{ \App\Support\Money::ngn($toNgn((float) $user->balance)) }}</p>
                </div>
            </div>

            <!-- Manual adjustment -->
            <div class="card">
                <h2 class="text-base font-semibold text-slate-900">Adjust balance</h2>
                <p class="mt-1 text-xs text-slate-500">Positive credits, negative debits. Recorded in the ledger with your note.</p>
                <form method="POST" action="{{ route('admin.users.adjust', $user) }}" class="mt-4 space-y-3">
                    @csrf
                    <div>
                        <label for="amount_ngn" class="field-label">Amount (₦, +/−)</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400">₦</span>
                            <input id="amount_ngn" type="number" step="1" name="amount_ngn" placeholder="e.g. 5000 or -2500" class="field-input pl-8" required>
                        </div>
                        <p class="mt-1 text-xs text-slate-400">Converted to the wallet's USD balance at the current rate.</p>
                        @error('amount_ngn') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="note" class="field-label">Reason / note</label>
                        <input id="note" type="text" name="note" maxlength="255" placeholder="e.g. goodwill credit for failed order" class="field-input" required>
                        @error('note') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="btn-primary w-full">Apply adjustment</button>
                </form>
            </div>

            @if ($user->hasRequestedDeletion())
                <!-- Pending deletion request -->
                <div class="card ring-1 ring-amber-200" style="background-color:#fffbeb;">
                    <h2 class="text-base font-semibold text-amber-800">Deletion requested</h2>
                    <p class="mt-1 text-xs text-amber-700">
                        {{ $user->email }} requested account deletion on
                        <span class="font-semibold">{{ $user->deletion_requested_at->format('M j, Y g:ia') }}</span>.
                        Approving de-identifies the account and disables login (their orders/deposits stay in the ledger).
                        Zero any wallet balance first.
                    </p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('admin.users.approve-deletion', $user) }}"
                              onsubmit="return confirm('Approve deletion for {{ $user->email }}? This de-identifies the account and disables login.');">
                            @csrf
                            <button type="submit" class="inline-flex items-center gap-2 rounded-[var(--radius-control)] bg-rose-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-700">
                                Approve &amp; delete
                            </button>
                        </form>
                        <form method="POST" action="{{ route('admin.users.dismiss-deletion', $user) }}">
                            @csrf
                            <button type="submit" class="btn-secondary">Dismiss request</button>
                        </form>
                    </div>
                </div>
            @endif

            @unless ($user->isAdmin())
                <!-- Danger zone -->
                <div class="card ring-1 ring-rose-100">
                    <h2 class="text-base font-semibold text-rose-700">Delete user</h2>
                    <p class="mt-1 text-xs text-slate-500">Permanently removes {{ $user->email }} along with all their orders, deposits and transactions. This can't be undone.</p>
                    <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="mt-4"
                          onsubmit="return confirm('Permanently delete {{ $user->email }} and all of their data? This cannot be undone.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-[var(--radius-control)] bg-rose-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            Delete user permanently
                        </button>
                    </form>
                </div>
            @endunless
        </div>

        <!-- Activity -->
        <div class="space-y-6 lg:col-span-2">
            <div class="list-card">
                <div class="border-b border-slate-100 px-6 py-4"><h2 class="text-sm font-semibold text-slate-900">Orders</h2></div>
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead><tr><th>Service</th><th>Number</th><th>Status</th><th>Price</th><th>Profit</th><th>Date</th></tr></thead>
                        <tbody>
                            @forelse ($user->orders as $o)
                                <tr>
                                    <td class="text-slate-700">{{ $o->service->name }}</td>
                                    <td class="font-mono text-xs">{{ $o->phone_number }}</td>
                                    <td><x-order-status-badge :status="$o->status" /></td>
                                    <td class="text-slate-600">{{ \App\Support\Money::ngn($toNgn((float) $o->user_price)) }}</td>
                                    <td class="{{ (float) $o->profit < 0 ? 'text-rose-600' : 'text-emerald-600' }}">{{ (float) $o->profit < 0 ? '-' : '' }}{{ \App\Support\Money::ngn($toNgn(abs((float) $o->profit))) }}</td>
                                    <td class="text-slate-500">{{ $o->created_at->format('M j') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-6 py-5 text-center text-slate-400">No orders.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="list-card">
                <div class="border-b border-slate-100 px-6 py-4"><h2 class="text-sm font-semibold text-slate-900">Deposits</h2></div>
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead><tr><th>Reference</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th></tr></thead>
                        <tbody>
                            @forelse ($user->deposits as $d)
                                <tr>
                                    <td class="font-mono text-xs">{{ $d->gateway_reference }}</td>
                                    <td class="font-semibold text-slate-800">{{ \App\Support\Money::depositAmount($d->amount_ngn, $d->amount_usd) }}</td>
                                    <td class="text-slate-600">{{ ucwords(str_replace('_', ' ', $d->method->value)) }}</td>
                                    <td><x-deposit-status-badge :status="$d->status" /></td>
                                    <td class="text-slate-500">{{ $d->created_at->format('M j') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-6 py-5 text-center text-slate-400">No deposits.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-layouts.admin>
