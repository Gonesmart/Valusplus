@php($funnel = $funnel ?? false)
<x-layouts.public :funnel="$funnel" title="Log in">
    <h2 class="text-xl font-semibold text-slate-900">Welcome back</h2>
    <p class="mt-1 text-sm text-slate-500">Log in to access your account.</p>

    <form method="POST" action="{{ route('login') }}" class="mt-6 space-y-5">
        @csrf

        <div>
            <label for="email" class="field-label">Email address</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="field-input">
            @error('email')
                <p class="field-error">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <div class="flex items-center justify-between">
                <label for="password" class="field-label">Password</label>
                <a href="{{ route('password.request') }}" class="text-sm font-semibold" style="color: var(--zone-accent);">Forgot password?</a>
            </div>
            <x-password-input id="password" name="password" autocomplete="current-password" required />
        </div>

        <div class="flex items-center justify-between">
            <label class="flex items-center gap-2 text-sm text-slate-600">
                <input type="checkbox" name="remember" class="rounded border-slate-300">
                Remember me
            </label>
        </div>

        <button type="submit" class="btn-primary w-full">Log in</button>

        <p class="text-center text-sm text-slate-500">
            Don't have an account?
            <a href="{{ $funnel ? route('get-started.register') : route('register') }}" class="font-semibold" style="color: var(--zone-accent);">Sign up</a>
        </p>
    </form>
</x-layouts.public>
