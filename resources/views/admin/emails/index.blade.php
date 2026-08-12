<x-layouts.admin title="Email Templates">
    <x-admin.page-header title="Email Templates" subtitle="Edit the transactional emails your customers receive">
        <x-slot:icon><x-icon.envelope class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    @if (session('status'))
        <div class="fade-in mb-6 rounded-[var(--radius-card)] px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-inset ring-emerald-200" style="background:#ecfdf5;">
            {{ session('status') }}
        </div>
    @endif

    <div class="space-y-6">
        @foreach ($templates as $t)
            <div class="card">
                <h2 class="text-base font-semibold text-slate-900">{{ $t['label'] }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $t['description'] }}</p>

                <div class="mt-3 flex flex-wrap items-center gap-1.5">
                    <span class="text-xs text-slate-400">Placeholders:</span>
                    @foreach ($t['placeholders'] as $p)
                        <code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600 ring-1 ring-slate-200/70">{{ $p }}</code>
                    @endforeach
                </div>

                <form method="POST" action="{{ route('admin.emails.update', $t['key']) }}" class="mt-4 space-y-4">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="field-label" for="subject_{{ $t['key'] }}">Subject</label>
                        <input id="subject_{{ $t['key'] }}" name="subject" type="text" value="{{ old('subject', $t['subject']) }}" class="field-input" required>
                        @error('subject') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="field-label" for="body_{{ $t['key'] }}">Body</label>
                        <textarea id="body_{{ $t['key'] }}" name="body" rows="9" class="field-input" required>{{ old('body', $t['body']) }}</textarea>
                        <p class="mt-1 text-xs text-slate-400">Plain text. Blank lines start a new paragraph. The Valusplus header, button and footer are added automatically.</p>
                        @error('body') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex items-center gap-4">
                        <button type="submit" class="btn-primary">Save changes</button>
                    </div>
                </form>

                <form method="POST" action="{{ route('admin.emails.reset', $t['key']) }}" class="mt-3 border-t border-slate-100 pt-3"
                      onsubmit="return confirm('Reset this email to the default wording?');">
                    @csrf
                    <button type="submit" class="text-sm font-medium text-slate-500 transition hover:text-rose-600">Reset to default</button>
                </form>
            </div>
        @endforeach
    </div>
</x-layouts.admin>
