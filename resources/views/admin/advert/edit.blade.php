<x-layouts.admin title="Advert">
    <div class="mx-auto max-w-2xl">
        <x-admin.page-header title="Advert" subtitle="A promo banner shown on Buy a Number, above the search">
            <x-slot:icon><x-icon.megaphone class="h-5 w-5" /></x-slot:icon>
        </x-admin.page-header>

        @if (session('status'))
            <div class="fade-in mb-6 rounded-[var(--radius-card)] px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-inset ring-emerald-200" style="background:#ecfdf5;">{{ session('status') }}</div>
        @endif

        <form method="POST" action="{{ route('admin.advert.update') }}" class="space-y-6">
            @csrf
            @method('PUT')

            <div class="accent-card fade-in">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">Show the advert</h2>
                        <p class="mt-1 text-sm text-slate-500">Turn the banner on or off for all customers.</p>
                    </div>
                    <label class="flex items-center gap-2.5 text-sm font-medium text-slate-700">
                        Shown
                        <span class="switch">
                            <input type="hidden" name="advert_enabled" value="0">
                            <input type="checkbox" name="advert_enabled" value="1" @checked(old('advert_enabled', $enabled))>
                            <span class="track"></span>
                        </span>
                    </label>
                </div>
            </div>

            <div class="accent-card fade-in">
                <h2 class="text-base font-semibold text-slate-900">Content</h2>
                <p class="mt-1 text-sm text-slate-500">Leave a field blank to use its default.</p>

                <div class="mt-4 space-y-4">
                    <div>
                        <label for="advert_heading" class="field-label">Heading</label>
                        <input id="advert_heading" type="text" name="advert_heading" maxlength="120"
                               value="{{ old('advert_heading', $heading) }}" placeholder="{{ $defaults['heading'] }}" class="field-input">
                        @error('advert_heading') <p class="field-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="advert_body" class="field-label">Body text</label>
                        <textarea id="advert_body" name="advert_body" rows="2" maxlength="300"
                                  placeholder="{{ $defaults['body'] }}" class="field-input">{{ old('advert_body', $body) }}</textarea>
                        @error('advert_body') <p class="field-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="advert_button_text" class="field-label">Button text</label>
                            <input id="advert_button_text" type="text" name="advert_button_text" maxlength="40"
                                   value="{{ old('advert_button_text', $buttonText) }}" placeholder="{{ $defaults['button_text'] }}" class="field-input">
                            @error('advert_button_text') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="advert_button_url" class="field-label">Button link</label>
                            <input id="advert_button_url" type="url" name="advert_button_url" maxlength="2000"
                                   value="{{ old('advert_button_url', $buttonUrl) }}" placeholder="https://…" class="field-input">
                            <p class="mt-1 text-xs text-slate-400">Where the button goes. Blank uses your support Telegram.</p>
                            @error('advert_button_url') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="btn-primary">Save advert</button>
            </div>
        </form>
    </div>
</x-layouts.admin>
