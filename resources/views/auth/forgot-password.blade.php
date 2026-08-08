<x-layouts.public title="Forgot password">
    <h2 class="text-xl font-semibold text-slate-900">Forgot your password?</h2>
    <p class="mt-1 text-sm text-slate-500">Enter your email and we'll send you a link to reset it.</p>

    @if (session('status'))
        <p class="mt-4 text-sm font-medium text-emerald-600">{{ session('status') }}</p>
        <p class="mt-1 text-sm text-slate-500">The email can take a moment to arrive. If you don't see it, you can request another after a minute.</p>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-5">
        @csrf

        <div>
            <label for="email" class="field-label">Email address</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="field-input">
            @error('email')
                <p class="field-error">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="btn-primary w-full">Email password reset link</button>

        <p class="text-center text-sm text-slate-500">
            <a href="{{ route('login') }}" class="font-semibold" style="color: var(--zone-accent);">Back to log in</a>
        </p>
    </form>
</x-layouts.public>
