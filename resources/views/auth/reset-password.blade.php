<x-layouts.public title="Reset password">
    <h2 class="text-xl font-semibold text-slate-900">Choose a new password</h2>
    <p class="mt-1 text-sm text-slate-500">Enter a new password for your account.</p>

    <form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-5">
        @csrf

        <input type="hidden" name="token" value="{{ $token }}">

        <div>
            <label for="email" class="field-label">Email address</label>
            <input id="email" type="email" name="email" value="{{ old('email', $email) }}" required autofocus autocomplete="username" class="field-input">
            @error('email')
                <p class="field-error">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="field-label">New password</label>
            <input id="password" type="password" name="password" required autocomplete="new-password" class="field-input">
            @error('password')
                <p class="field-error">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password_confirmation" class="field-label">Confirm new password</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" class="field-input">
        </div>

        <button type="submit" class="btn-primary w-full">Reset password</button>
    </form>
</x-layouts.public>
