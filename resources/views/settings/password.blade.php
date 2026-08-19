<x-dynamic-component :component="$layout" title="Change password">
    <div class="mx-auto max-w-lg">
        <div class="card">
            <h2 class="text-lg font-semibold text-slate-900">Change password</h2>
            <p class="mt-1 text-sm text-slate-500">Use at least 8 characters. You'll stay signed in on this device.</p>

            <form method="POST" action="{{ route('account.password.update') }}" class="mt-5 space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label class="field-label" for="current_password">Current password</label>
                    <input type="password" name="current_password" id="current_password" class="field-input" required autocomplete="current-password">
                    @error('current_password')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="field-label" for="password">New password</label>
                    <input type="password" name="password" id="password" class="field-input" required autocomplete="new-password">
                    @error('password')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="field-label" for="password_confirmation">Confirm new password</label>
                    <input type="password" name="password_confirmation" id="password_confirmation" class="field-input" required autocomplete="new-password">
                </div>

                <div class="pt-2">
                    <button type="submit" class="btn-primary">Update password</button>
                </div>
            </form>
        </div>

        @unless (auth()->user()->isAdmin())
            <div class="card mt-6 ring-1 ring-rose-100">
                <h2 class="text-lg font-semibold text-rose-700">Delete account</h2>

                @if (auth()->user()->hasRequestedDeletion())
                    <div class="mt-3 rounded-[var(--radius-control)] bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">
                        You requested to delete your account on
                        <span class="font-semibold">{{ auth()->user()->deletion_requested_at->format('M j, Y') }}</span>.
                        It's pending review by our team. Your account stays active until then. You can cancel below if you change your mind.
                    </div>
                    <form method="POST" action="{{ route('account.deletion.cancel') }}" class="mt-4">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-secondary">Cancel deletion request</button>
                    </form>
                @else
                    <p class="mt-1 text-sm text-slate-500">
                        Request to have your account deleted. Our team will review and remove it manually, this scrubs your
                        personal details and disables login. Spend or withdraw any wallet balance first.
                    </p>
                    <form method="POST" action="{{ route('account.deletion.request') }}" class="mt-4 space-y-4"
                          onsubmit="return confirm('Request account deletion? Our team will review and remove your account.');">
                        @csrf
                        <div>
                            <label class="field-label" for="delete_password">Confirm your password</label>
                            <input type="password" name="password" id="delete_password" class="field-input" required autocomplete="current-password">
                            @error('password') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <button type="submit" class="rounded-full bg-rose-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-700">Request account deletion</button>
                    </form>
                @endif
            </div>
        @endunless
    </div>
</x-dynamic-component>
