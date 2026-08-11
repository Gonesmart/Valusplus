<x-layouts.admin title="Announcement">
    <div class="mx-auto max-w-2xl">
        <x-admin.page-header title="Announcement" subtitle="A dismissible popup shown to logged-in customers · plain text only, ships empty">
            <x-slot:icon><x-icon.grid class="h-5 w-5" /></x-slot:icon>
        </x-admin.page-header>

        <form method="POST" action="{{ route('admin.announcement.update') }}" class="space-y-6">
            @csrf
            @method('PUT')

            <div class="accent-card fade-in">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-semibold text-slate-900">Content</h2>
                    <label class="flex items-center gap-2.5 text-sm font-medium text-slate-700">
                        Active
                        <span class="switch">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $announcement->is_active))>
                            <span class="track"></span>
                        </span>
                    </label>
                </div>
                <p class="mt-1 text-sm text-slate-500">
                    Plain text only, line breaks are preserved, no HTML/markdown is rendered. Leave inactive or empty to
                    show nothing. Editing content re-shows the popup to customers who already dismissed it.
                </p>

                <div class="mt-4">
                    <label for="body" class="field-label">Message</label>
                    <textarea id="body" name="body" rows="5" maxlength="2000" class="field-input">{{ old('body', $announcement->body) }}</textarea>
                    @error('body') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="accent-card fade-in">
                <h2 class="text-base font-semibold text-slate-900">Buttons</h2>
                <p class="mt-1 text-sm text-slate-500">Up to two optional call-to-action buttons. Only http(s) links are accepted.</p>

                <div class="mt-4 space-y-4">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="button_1_label" class="field-label">Button 1 label</label>
                            <input id="button_1_label" type="text" name="button_1_label" maxlength="40"
                                   value="{{ old('button_1_label', $announcement->button_1_label) }}" class="field-input">
                            @error('button_1_label') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="button_1_url" class="field-label">Button 1 URL</label>
                            <input id="button_1_url" type="url" name="button_1_url" placeholder="https://…"
                                   value="{{ old('button_1_url', $announcement->button_1_url) }}" class="field-input">
                            @error('button_1_url') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="button_2_label" class="field-label">Button 2 label</label>
                            <input id="button_2_label" type="text" name="button_2_label" maxlength="40"
                                   value="{{ old('button_2_label', $announcement->button_2_label) }}" class="field-input">
                            @error('button_2_label') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="button_2_url" class="field-label">Button 2 URL</label>
                            <input id="button_2_url" type="url" name="button_2_url" placeholder="https://…"
                                   value="{{ old('button_2_url', $announcement->button_2_url) }}" class="field-input">
                            @error('button_2_url') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="btn-primary">Save announcement</button>
            </div>
        </form>
    </div>
</x-layouts.admin>
