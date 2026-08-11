<x-layouts.dashboard title="API Keys">
    <div class="mx-auto max-w-3xl">
        <div class="mb-6 flex items-center gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-pine/10 text-pine">
                <x-icon.key class="h-5 w-5" />
            </span>
            <div>
                <h1 class="text-xl font-semibold text-slate-900">API Keys</h1>
                <p class="text-sm text-slate-500">Build on the {{ config('app.name') }} SMS API. Your API balance is your wallet balance. Keep keys secret, treat them like a password.</p>
            </div>
        </div>

        {{-- The secret is shown exactly once, right after creation. --}}
        @if (session('new_api_key'))
            <div class="card mb-6 ring-1 ring-emerald-200">
                <div class="flex items-center gap-2">
                    <x-icon.check-circle class="h-4 w-4 shrink-0 text-emerald-500" />
                    <p class="text-sm font-semibold text-slate-900">Your new API key</p>
                </div>
                <p class="mt-1 text-xs text-slate-500">Copy it now. For your security we do not store it and cannot show it again.</p>
                <div class="mt-3 flex items-center gap-2 rounded-[var(--radius-control)] bg-pine px-3 py-2.5">
                    <code class="min-w-0 flex-1 truncate font-mono text-sm text-cream" id="new-key">{{ session('new_api_key') }}</code>
                    <button type="button" class="shrink-0 rounded-md bg-white/10 px-2.5 py-1 text-xs font-medium text-cream transition hover:bg-white/20" onclick="navigator.clipboard.writeText(document.getElementById('new-key').textContent).then(()=>{this.textContent='Copied';})">Copy</button>
                </div>
            </div>
        @endif

        {{-- Create a key --}}
        <div class="card mb-6">
            <h2 class="text-sm font-semibold text-slate-900">Create a key</h2>
            <form method="POST" action="{{ route('account.api-keys.store') }}" class="mt-4 space-y-4">
                @csrf
                <div>
                    <label for="name" class="field-label">Key name</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" placeholder="e.g. Production server" class="field-input" required>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <span class="field-label">Scopes</span>
                    <div class="mt-1 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        @foreach ($scopes as $scope)
                            <label class="flex items-center justify-between gap-3 rounded-[var(--radius-control)] border border-slate-200 px-3 py-2 text-sm text-slate-700">
                                <code class="min-w-0 flex-1 truncate font-mono text-xs">{{ $scope }}</code>
                                <span class="switch shrink-0">
                                    <input type="checkbox" name="scopes[]" value="{{ $scope }}" @checked(in_array($scope, old('scopes', $scopes), true))>
                                    <span class="track"></span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('scopes') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="btn-primary">Create key</button>
            </form>
        </div>

        {{-- Existing keys --}}
        <div class="card">
            <h2 class="mb-3 text-sm font-semibold text-slate-900">Your keys</h2>
            @forelse ($keys as $key)
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 py-3 first:border-t-0 first:pt-0">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-slate-800">
                            {{ $key->name }}
                            @if (! $key->isActive())
                                <span class="ml-1 rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-medium text-rose-600">Revoked</span>
                            @endif
                        </p>
                        <p class="mt-0.5 font-mono text-xs text-slate-400">{{ $key->prefix }}…{{ $key->last_four }}</p>
                        <p class="mt-1 text-xs text-slate-400">
                            {{ implode(', ', $key->scopes ?? []) }}
                            · {{ $key->last_used_at ? 'last used '.$key->last_used_at->diffForHumans() : 'never used' }}
                        </p>
                    </div>
                    @if ($key->isActive())
                        <form method="POST" action="{{ route('account.api-keys.destroy', $key) }}" onsubmit="return confirm('Revoke this key? Any app using it will stop working immediately.')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-sm font-medium text-rose-600 hover:text-rose-700">Revoke</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="text-sm text-slate-400">No API keys yet. Create one above to start using the SMS API.</p>
            @endforelse
        </div>

        <p class="mt-4 text-center text-xs text-slate-400">
            Base URL: <code class="font-mono">{{ url('/api/v1/sms') }}</code> · Authenticate with <code class="font-mono">Authorization: Bearer &lt;key&gt;</code>
        </p>
    </div>
</x-layouts.dashboard>
