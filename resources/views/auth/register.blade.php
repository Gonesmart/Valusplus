@php($funnel = $funnel ?? false)
<x-layouts.public :funnel="$funnel" title="Create account">
    <h2 class="text-xl font-semibold text-slate-900">Create your account</h2>
    <p class="mt-1 text-sm text-slate-500">Create your account to access your digital services.</p>

    <form method="POST" action="{{ route('register') }}" class="mt-6 space-y-5">
        @csrf

        <div>
            <label for="name" class="field-label">Full name</label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" required autofocus autocomplete="name" class="field-input">
            @error('name')
                <p class="field-error">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="email" class="field-label">Email address</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username" class="field-input">
            @error('email')
                <p class="field-error">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="field-label">Password</label>
            <x-password-input id="password" name="password" autocomplete="new-password" required />
            @error('password')
                <p class="field-error">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password_confirmation" class="field-label">Confirm password</label>
            <x-password-input id="password_confirmation" name="password_confirmation" autocomplete="new-password" required />
        </div>

        <button type="submit" class="btn-primary w-full">Create account</button>

        <p class="text-center text-sm text-slate-500">
            Already have an account?
            <a href="{{ $funnel ? route('get-started.login') : route('login') }}" class="font-semibold" style="color: var(--zone-accent);">Log in</a>
        </p>
    </form>
</x-layouts.public>
