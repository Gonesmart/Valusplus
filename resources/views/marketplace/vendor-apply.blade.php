<x-layouts.dashboard title="Become a Vendor">
    <div class="mx-auto max-w-2xl">
        <div class="mb-6 flex items-center gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-pine/10 text-pine">
                <x-icon.grid class="h-5 w-5" />
            </span>
            <div>
                <h1 class="text-xl font-semibold text-slate-900">Become a Vendor</h1>
                <p class="text-sm text-slate-500">Sell digital products on the {{ config('app.name') }} marketplace.</p>
            </div>
        </div>

        @if ($isVendor)
            <div class="card text-center">
                <p class="text-sm font-semibold text-slate-900">You are an approved vendor.</p>
                <a href="{{ route('vendor.dashboard') }}" class="btn-primary mt-3">Go to your vendor dashboard</a>
            </div>
        @elseif ($application && $application->status->value === 'pending')
            <div class="card">
                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-700">Under review</span>
                <p class="mt-3 text-sm text-slate-600">Your application to sell <span class="font-medium text-slate-800">{{ $application->product_type }}</span> is being reviewed. We approve vendors manually to keep the marketplace safe, you will be notified once a decision is made.</p>
            </div>
        @else
            @if ($application && $application->status->value === 'rejected')
                <div class="mb-6 rounded-[var(--radius-control)] bg-rose-50 px-4 py-3 text-sm text-rose-700 ring-1 ring-inset ring-rose-200">
                    Your previous application was not approved.@if ($application->admin_notes) Reason: {{ $application->admin_notes }}@endif You may apply again below.
                </div>
            @endif

            {{-- Anti-fraud notice, shown up front on the apply surface. --}}
            <div class="card mb-6 ring-1 ring-amber-200">
                <p class="text-sm font-semibold text-slate-900">Before you apply</p>
                <p class="mt-1 text-sm text-slate-600">You may only list digital products and accounts that you <span class="font-medium text-slate-800">own or are authorised to resell</span>. Stolen, hacked, compromised, or unauthorised accounts are strictly prohibited and will result in removal. See our <a href="{{ route('policy') }}" class="font-medium text-pine underline" target="_blank" rel="noopener">Anti-Fraud Policy</a>.</p>
            </div>

            <form method="POST" action="{{ route('vendor.apply.store') }}" class="card space-y-4">
                @csrf
                <div>
                    <label for="display_name" class="field-label">Vendor / store name</label>
                    <input id="display_name" name="display_name" type="text" value="{{ old('display_name', auth()->user()->name) }}" class="field-input" required>
                    @error('display_name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="product_type" class="field-label">What do you want to sell?</label>
                    <input id="product_type" name="product_type" type="text" value="{{ old('product_type') }}" placeholder="e.g. VPN accounts, software licences, hosting" class="field-input" required>
                    @error('product_type') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="description" class="field-label">Tell us about your products</label>
                    <textarea id="description" name="description" rows="4" class="field-input" required placeholder="What you sell, where you source it, and why you are authorised to resell it.">{{ old('description') }}</textarea>
                    @error('description') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="links" class="field-label">Sample links <span class="text-slate-400">(optional)</span></label>
                    <textarea id="links" name="links" rows="2" class="field-input" placeholder="Links to storefronts or samples we can review.">{{ old('links') }}</textarea>
                    @error('links') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <label class="flex items-start gap-3 rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3">
                    <input type="checkbox" name="rights_attested" value="1" @checked(old('rights_attested')) class="mt-0.5 rounded border-slate-300 text-pine focus:ring-pine" required>
                    <span class="text-sm text-slate-700">I confirm I own, or am authorised to resell, every account I list, and I agree to the <a href="{{ route('policy') }}" class="font-medium text-pine underline" target="_blank" rel="noopener">Anti-Fraud Policy</a> and <a href="{{ route('terms') }}" class="font-medium text-pine underline" target="_blank" rel="noopener">Terms</a>.</span>
                </label>
                @error('rights_attested') <p class="field-error">{{ $message }}</p> @enderror

                <button type="submit" class="btn-primary w-full justify-center">Submit application</button>
            </form>
        @endif
    </div>
</x-layouts.dashboard>
