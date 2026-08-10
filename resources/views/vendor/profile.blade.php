<x-layouts.dashboard title="Vendor Profile">
    <div class="mb-6 flex items-center gap-3">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-pine/10 text-pine">
            <x-icon.users class="h-5 w-5" />
        </span>
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Vendor Profile</h1>
            <p class="text-sm text-slate-500">How you appear to buyers, and where we send your payouts.</p>
        </div>
    </div>

    <div class="mx-auto max-w-2xl card">
        <form method="POST" action="{{ route('vendor.profile.update') }}" class="space-y-5">
            @csrf
            @method('PUT')

            <div>
                <label class="field-label" for="display_name">Display name</label>
                <input id="display_name" name="display_name" type="text" required maxlength="100"
                       value="{{ old('display_name', $vendor->display_name) }}" class="field-input">
                <p class="mt-1 text-xs text-slate-400">Shown on every product you sell.</p>
                @error('display_name')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="field-label" for="bio">Public bio <span class="text-slate-400">(optional)</span></label>
                <textarea id="bio" name="bio" rows="3" maxlength="500" class="field-input"
                          placeholder="A short line about what you sell and your delivery times.">{{ old('bio', $vendor->bio) }}</textarea>
                @error('bio')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="field-label" for="payout_details">Default payout account <span class="text-slate-400">(optional)</span></label>
                <textarea id="payout_details" name="payout_details" rows="2" maxlength="500" class="field-input"
                          placeholder="Bank name, account number, account name.">{{ old('payout_details', $vendor->payout_details) }}</textarea>
                <p class="mt-1 text-xs text-slate-400">Prefilled on the payout form. We only pay to this account.</p>
                @error('payout_details')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>

            <button type="submit" class="btn-primary">Save profile</button>
        </form>
    </div>
</x-layouts.dashboard>
