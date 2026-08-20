<x-layouts.admin title="Settings">
    <div class="mx-auto max-w-2xl">
        <x-admin.page-header title="Settings" subtitle="Pricing controls · replaces the tinker commands, effective on next request">
            <x-slot:icon><x-icon.cog class="h-5 w-5" /></x-slot:icon>
        </x-admin.page-header>

        <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-6">
            @csrf
            @method('PUT')

            <!-- Exchange rate -->
            <div class="accent-card fade-in">
                <h2 class="text-base font-semibold text-slate-900">USD → NGN Exchange Rate</h2>
                <p class="mt-1 text-sm text-slate-500">
                    Wallets are held in USD; customers pay in NGN. The effective rate is
                    <span class="font-semibold text-slate-700">rate × (1 + buffer%)</span>, the buffer is your FX margin.
                </p>

                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="usd_ngn_rate" class="field-label">Base rate (₦ per $1)</label>
                        <input id="usd_ngn_rate" type="number" step="0.01" name="usd_ngn_rate"
                               value="{{ old('usd_ngn_rate', $usdNgnRate) }}" class="field-input">
                        @error('usd_ngn_rate') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="usd_ngn_buffer_percent" class="field-label">Buffer (%)</label>
                        <input id="usd_ngn_buffer_percent" type="number" step="0.01" name="usd_ngn_buffer_percent"
                               value="{{ old('usd_ngn_buffer_percent', $buffer) }}" class="field-input">
                        @error('usd_ngn_buffer_percent') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="mt-4 flex items-center gap-2 rounded-[var(--radius-control)] px-4 py-3 text-sm" style="background-color: var(--zone-accent-soft); color: var(--zone-accent);">
                    <x-icon.chart class="h-4 w-4 shrink-0" />
                    Current cached effective rate: <strong>₦{{ number_format($effectiveRate, 2) }}</strong> per $1
                </div>
            </div>

            <!-- Markup -->
            <div class="accent-card fade-in">
                <h2 class="text-base font-semibold text-slate-900">Default Markup</h2>
                <p class="mt-1 text-sm text-slate-500">Applied to every service's provider cost, unless a per-service override is set.</p>
                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="default_markup_percentage" class="field-label">Global markup (%)</label>
                        <input id="default_markup_percentage" type="number" step="0.01" name="default_markup_percentage"
                               value="{{ old('default_markup_percentage', $markup) }}" class="field-input">
                        @error('default_markup_percentage') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="min_profit_ngn" class="field-label">Minimum profit per rental (₦)</label>
                        <input id="min_profit_ngn" type="number" step="0.01" min="0" name="min_profit_ngn"
                               value="{{ old('min_profit_ngn', $minProfitNgn) }}" class="field-input">
                        <p class="mt-1 text-xs text-slate-400">The buy waterfall won't fulfil a rental below this profit; if no provider qualifies the customer is refunded and sees "temporarily unavailable". 0 = off (always fulfil).</p>
                        @error('min_profit_ngn') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            <!-- Max-price buffer (Daisy/Hero surge-price guard) -->
            <div class="accent-card fade-in">
                <h2 class="text-base font-semibold text-slate-900">Provider Max-Price Buffer</h2>
                <p class="mt-1 text-sm text-slate-500">
                    Daisy and Hero surge-price and require a max_price ceiling on every rent call. We send
                    <span class="font-semibold text-slate-700">our synced cost × (1 + this%)</span>, too low and normal
                    price drift fails rentals as "unavailable"; too high and a real surge could go through.
                </p>
                <div class="mt-4 max-w-xs">
                    <label for="provider_max_price_buffer_percent" class="field-label">Buffer (%)</label>
                    <input id="provider_max_price_buffer_percent" type="number" step="0.01" name="provider_max_price_buffer_percent"
                           value="{{ old('provider_max_price_buffer_percent', $maxPriceBuffer) }}" class="field-input">
                    @error('provider_max_price_buffer_percent') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <!-- Support & community links -->
            <div class="accent-card fade-in">
                <h2 class="text-base font-semibold text-slate-900">Support &amp; Community</h2>
                <p class="mt-1 text-sm text-slate-500">Links shown in the footer, sidebar and account menu. Paste full URLs (e.g. <span class="font-medium text-slate-700">https://t.me/yourchannel</span>). Leave blank to hide a link.</p>
                <div class="mt-4 grid grid-cols-1 gap-4">
                    <div>
                        <label for="support_telegram_url" class="field-label">Support Telegram URL</label>
                        <input id="support_telegram_url" type="url" name="support_telegram_url" placeholder="https://t.me/valusplussupport"
                               value="{{ old('support_telegram_url', $supportTelegramUrl) }}" class="field-input">
                        @error('support_telegram_url') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="support_community_url" class="field-label">Community Telegram URL</label>
                        <input id="support_community_url" type="url" name="support_community_url" placeholder="https://t.me/valusplus"
                               value="{{ old('support_community_url', $supportCommunityUrl) }}" class="field-input">
                        @error('support_community_url') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            <!-- Manual bank-transfer deposits -->
            <div class="accent-card fade-in">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-base font-semibold text-slate-900">Manual Bank Transfer</h2>
                    @if ($manualDepositEnabled)
                        <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-700">On</span>
                    @else
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-500">Off</span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-slate-500">
                    Lets customers fund by transferring to your own bank account and uploading a receipt.
                    Deposits stay <span class="font-medium text-slate-700">Pending</span> until you approve them on the
                    <a href="{{ route('admin.deposits.index') }}" class="font-medium underline" style="color: var(--zone-primary);">Deposits</a> page.
                </p>

                <label class="mt-4 flex items-center justify-between gap-4 rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3">
                    <span class="min-w-0">
                        <span class="block text-sm font-medium text-slate-800">Show bank transfer on the Fund Wallet page</span>
                        <span class="block text-xs text-slate-400">Only shown to customers once an account number is set below.</span>
                    </span>
                    <span class="switch">
                        <input type="hidden" name="manual_deposit_enabled" value="0">
                        <input type="checkbox" name="manual_deposit_enabled" value="1" @checked($manualDepositEnabled)>
                        <span class="track"></span>
                    </span>
                </label>

                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="manual_bank_name" class="field-label">Bank name</label>
                        <input id="manual_bank_name" type="text" name="manual_bank_name" placeholder="e.g. OPay"
                               value="{{ old('manual_bank_name', $manualBankName) }}" class="field-input">
                        @error('manual_bank_name') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="manual_account_number" class="field-label">Account number</label>
                        <input id="manual_account_number" type="text" name="manual_account_number" inputmode="numeric" placeholder="e.g. 8012345678"
                               value="{{ old('manual_account_number', $manualAccountNumber) }}" class="field-input">
                        @error('manual_account_number') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="manual_account_name" class="field-label">Account name</label>
                        <input id="manual_account_name" type="text" name="manual_account_name" placeholder="e.g. Valusplus Ltd"
                               value="{{ old('manual_account_name', $manualAccountName) }}" class="field-input">
                        @error('manual_account_name') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="manual_deposit_instructions" class="field-label">Extra instructions <span class="font-normal text-slate-400">(optional)</span></label>
                        <textarea id="manual_deposit_instructions" name="manual_deposit_instructions" rows="2"
                                  placeholder="e.g. Use your email as the transfer narration."
                                  class="field-input">{{ old('manual_deposit_instructions', $manualDepositInstructions) }}</textarea>
                        @error('manual_deposit_instructions') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            <!-- Provider API keys (encrypted, write-only) -->
            <div class="accent-card fade-in">
                <h2 class="text-base font-semibold text-slate-900">Provider API Keys</h2>
                <p class="mt-1 text-sm text-slate-500">
                    Stored <span class="font-semibold text-slate-700">encrypted at rest</span>. The saved key is never
                    shown again, only a masked hint. Leave a field blank to keep the current key; paste a new key to replace it.
                </p>

                <div class="mt-4 space-y-4">
                    <div>
                        <label for="smspool_api_key" class="field-label">SMSPool API key</label>
                        <input id="smspool_api_key" type="password" name="smspool_api_key" value=""
                               autocomplete="off" autocorrect="off" spellcheck="false"
                               placeholder="{{ $smspoolKeyHint ? 'Current: '.$smspoolKeyHint.', paste to replace' : 'Not set, paste key' }}"
                               class="field-input">
                        <p class="mt-1 text-xs text-slate-400">
                            @if ($smspoolKeyHint)
                                Current key: <span class="font-mono">{{ $smspoolKeyHint }}</span>
                            @else
                                No key stored, using the <span class="font-mono">.env</span> fallback.
                            @endif
                        </p>
                        @error('smspool_api_key') <p class="field-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="getatext_api_key" class="field-label">Get A Text API key</label>
                        <input id="getatext_api_key" type="password" name="getatext_api_key" value=""
                               autocomplete="off" autocorrect="off" spellcheck="false"
                               placeholder="{{ $getatextKeyHint ? 'Current: '.$getatextKeyHint.', paste to replace' : 'Not set, paste key' }}"
                               class="field-input">
                        <p class="mt-1 text-xs text-slate-400">
                            @if ($getatextKeyHint)
                                Current key: <span class="font-mono">{{ $getatextKeyHint }}</span>
                            @else
                                No key stored, using the <span class="font-mono">.env</span> fallback.
                            @endif
                        </p>
                        @error('getatext_api_key') <p class="field-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="daisy_api_key" class="field-label">Daisy API key</label>
                        <input id="daisy_api_key" type="password" name="daisy_api_key" value=""
                               autocomplete="off" autocorrect="off" spellcheck="false"
                               placeholder="{{ $daisyKeyHint ? 'Current: '.$daisyKeyHint.', paste to replace' : 'Not set, paste key' }}"
                               class="field-input">
                        <p class="mt-1 text-xs text-slate-400">
                            @if ($daisyKeyHint)
                                Current key: <span class="font-mono">{{ $daisyKeyHint }}</span>
                            @else
                                No key stored, using the <span class="font-mono">.env</span> fallback.
                            @endif
                        </p>
                        @error('daisy_api_key') <p class="field-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="hero_api_key" class="field-label">Hero API key</label>
                        <input id="hero_api_key" type="password" name="hero_api_key" value=""
                               autocomplete="off" autocorrect="off" spellcheck="false"
                               placeholder="{{ $heroKeyHint ? 'Current: '.$heroKeyHint.', paste to replace' : 'Not set, paste key' }}"
                               class="field-input">
                        <p class="mt-1 text-xs text-slate-400">
                            @if ($heroKeyHint)
                                Current key: <span class="font-mono">{{ $heroKeyHint }}</span>
                            @else
                                No key stored, using the <span class="font-mono">.env</span> fallback.
                            @endif
                        </p>
                        @error('hero_api_key') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            <!-- eSIM providers (toggles + encrypted credentials) -->
            <div class="accent-card fade-in">
                <h2 class="text-base font-semibold text-slate-900">eSIM Providers</h2>
                <p class="mt-1 text-sm text-slate-500">
                    Credentials are stored <span class="font-semibold text-slate-700">encrypted at rest</span> (blank keeps
                    the current value). Enable a provider, save, then sync its catalogue on the
                    <a href="{{ route('admin.esim.providers.index') }}" class="font-medium text-pine underline">eSIM Providers</a> page.
                </p>

                <label class="mt-4 flex items-center justify-between gap-4 rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3">
                    <span class="min-w-0">
                        <span class="block text-sm font-medium text-slate-800">Show eSIM storefront to customers</span>
                        <span class="block text-xs text-slate-400">Master switch for the "Buy eSIM" / "My eSIMs" pages. Keep off until a provider is enabled and plans are priced.</span>
                    </span>
                    <span class="switch">
                        <input type="hidden" name="esim_enabled" value="0">
                        <input type="checkbox" name="esim_enabled" value="1" @checked($esimEnabled)>
                        <span class="track"></span>
                    </span>
                </label>

                <label class="mt-3 flex items-center justify-between gap-4 rounded-[var(--radius-control)] px-4 py-3 {{ $esimComingSoon ? 'bg-amber-50' : 'bg-slate-50' }}">
                    <span class="min-w-0">
                        <span class="block text-sm font-medium text-slate-800">Show eSIM as "Coming soon"</span>
                        <span class="block text-xs text-slate-400">Keeps the eSIM menu visible but shows a coming-soon holding page instead of the storefront. Admins still see the live store. (The master switch above must be on.)</span>
                    </span>
                    <span class="switch">
                        <input type="hidden" name="esim_coming_soon" value="0">
                        <input type="checkbox" name="esim_coming_soon" value="1" @checked($esimComingSoon)>
                        <span class="track"></span>
                    </span>
                </label>

                <div class="mt-5 space-y-6">
                    <div>
                        <label class="flex items-center gap-3">
                            <span class="switch">
                                <input type="hidden" name="esim_access_enabled" value="0">
                                <input type="checkbox" name="esim_access_enabled" value="1" @checked($esimAccessEnabled)>
                                <span class="track"></span>
                            </span>
                            <span class="text-sm font-semibold text-slate-700">Enable eSIM Access</span>
                        </label>
                        <div class="mt-3 space-y-4">
                            <div>
                                <label for="esim_access_code" class="field-label">Access code</label>
                                <input id="esim_access_code" type="password" name="esim_access_code" value=""
                                       autocomplete="off" autocorrect="off" spellcheck="false"
                                       placeholder="{{ $esimAccessCodeHint ? 'Current: '.$esimAccessCodeHint.', paste to replace' : 'Not set, paste code' }}"
                                       class="field-input">
                                <p class="mt-1 text-xs text-slate-400">
                                    @if ($esimAccessCodeHint) Current: <span class="font-mono">{{ $esimAccessCodeHint }}</span>
                                    @else No code stored, using the <span class="font-mono">.env</span> fallback. @endif
                                </p>
                                @error('esim_access_code') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="esim_access_secret" class="field-label">Secret key</label>
                                <input id="esim_access_secret" type="password" name="esim_access_secret" value=""
                                       autocomplete="off" autocorrect="off" spellcheck="false"
                                       placeholder="{{ $esimAccessSecretHint ? 'Current: '.$esimAccessSecretHint.', paste to replace' : 'Not set, paste key' }}"
                                       class="field-input">
                                <p class="mt-1 text-xs text-slate-400">
                                    @if ($esimAccessSecretHint) Current: <span class="font-mono">{{ $esimAccessSecretHint }}</span>
                                    @else No key stored, using the <span class="font-mono">.env</span> fallback. @endif
                                </p>
                                @error('esim_access_secret') <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </div>

                    <div class="border-t border-slate-100"></div>

                    <div>
                        <label class="flex items-center gap-3">
                            <span class="switch">
                                <input type="hidden" name="esim_go_enabled" value="0">
                                <input type="checkbox" name="esim_go_enabled" value="1" @checked($esimGoEnabled)>
                                <span class="track"></span>
                            </span>
                            <span class="text-sm font-semibold text-slate-700">Enable eSIM Go</span>
                        </label>
                        <div class="mt-3">
                            <label for="esim_go_api_key" class="field-label">API key</label>
                            <input id="esim_go_api_key" type="password" name="esim_go_api_key" value=""
                                   autocomplete="off" autocorrect="off" spellcheck="false"
                                   placeholder="{{ $esimGoApiKeyHint ? 'Current: '.$esimGoApiKeyHint.', paste to replace' : 'Not set, paste key' }}"
                                   class="field-input">
                            <p class="mt-1 text-xs text-slate-400">
                                @if ($esimGoApiKeyHint) Current: <span class="font-mono">{{ $esimGoApiKeyHint }}</span>
                                @else No key stored, using the <span class="font-mono">.env</span> fallback. @endif
                            </p>
                            @error('esim_go_api_key') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>
            </div>

            <!-- Marketplace go-live switch -->
            <div class="accent-card fade-in">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-base font-semibold text-slate-900">Marketplace</h2>
                    @if ($marketplaceEnabled)
                        <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-700">Live</span>
                    @else
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-500">Off</span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-slate-500">
                    Master switch for the vendor Marketplace, the "Marketplace" / "My Purchases" pages, vendor
                    applications, and vendor dashboards. While off, none of it is reachable by customers.
                </p>

                <div class="mt-4 grid grid-cols-2 gap-3 sm:max-w-sm">
                    <div class="rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3">
                        <p class="text-xs text-slate-400">Active vendors</p>
                        <p class="text-lg font-semibold text-slate-900">{{ number_format($marketplaceVendorCount) }}</p>
                    </div>
                    <div class="rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3">
                        <p class="text-xs text-slate-400">Live products</p>
                        <p class="text-lg font-semibold text-slate-900">{{ number_format($marketplaceProductCount) }}</p>
                    </div>
                </div>

                <label class="mt-4 flex items-center justify-between gap-4 rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3">
                    <span class="min-w-0">
                        <span class="block text-sm font-medium text-slate-800">Show the Marketplace to customers</span>
                        <span class="block text-xs text-slate-400">Turn on once you have approved vendors with priced, in-stock products. Takes effect on save.</span>
                    </span>
                    <span class="switch">
                        <input type="hidden" name="marketplace_enabled" value="0">
                        <input type="checkbox" name="marketplace_enabled" value="1" @checked($marketplaceEnabled)>
                        <span class="track"></span>
                    </span>
                </label>
            </div>

            <!-- Maintenance mode -->
            <div class="accent-card fade-in">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-base font-semibold text-slate-900">Maintenance mode</h2>
                    @if ($maintenanceMode)
                        <span class="rounded-full bg-rose-100 px-3 py-1 text-xs font-semibold text-rose-700">Site down</span>
                    @else
                        <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-700">Live</span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-slate-500">
                    When on, <span class="font-medium text-slate-700">every page</span> (including login) shows a branded
                    "We'll be right back" wall. Already signed-in admins keep full access, and payment webhooks keep
                    processing. Takes effect on save.
                </p>

                <label class="mt-4 flex items-center justify-between gap-4 rounded-[var(--radius-control)] px-4 py-3 {{ $maintenanceMode ? 'bg-rose-50' : 'bg-slate-50' }}">
                    <span class="min-w-0">
                        <span class="block text-sm font-medium text-slate-800">Put the site into maintenance</span>
                        <span class="block text-xs text-slate-400">The whole site goes offline for the public; admins signed in here keep working.</span>
                    </span>
                    <span class="switch">
                        <input type="hidden" name="maintenance_mode" value="0">
                        <input type="checkbox" name="maintenance_mode" value="1" @checked($maintenanceMode)>
                        <span class="track"></span>
                    </span>
                </label>

                <div class="mt-4 rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3">
                    <p class="text-sm font-medium text-slate-800">Your admin unlock link</p>
                    <p class="mt-1 text-xs text-slate-500">If you ever get logged out while the site is down, open this link to reach the login page (it's the only way past the wall). Keep it private.</p>
                    <x-copyable :value="$maintenanceUnlockUrl" text-class="mt-2 block break-all font-mono text-xs text-pine" label="Copy unlock link" />
                </div>
            </div>

            <!-- Payment Gateway Keys (encrypted, write-only) -->
            <div class="accent-card fade-in">
                <h2 class="text-base font-semibold text-slate-900">Payment Gateway Keys</h2>
                <p class="mt-1 text-sm text-slate-500">
                    Stored <span class="font-semibold text-slate-700">encrypted at rest</span>, same as the provider
                    keys above. The saved key is never shown again, only a masked hint. Leave a field blank to keep
                    the current key. "Test connection" is read-only, it never creates an order or a payment.
                </p>

                <div class="mt-4 space-y-6">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-700">TransactPay</h3>
                        <div class="mt-3 space-y-4">
                            <div>
                                <label for="transactpay_public_key" class="field-label">Public key</label>
                                <input id="transactpay_public_key" type="password" name="transactpay_public_key" value=""
                                       autocomplete="off" autocorrect="off" spellcheck="false"
                                       placeholder="{{ $transactpayPublicKeyHint ? 'Current: '.$transactpayPublicKeyHint.', paste to replace' : 'Not set, paste key' }}"
                                       class="field-input">
                                <p class="mt-1 text-xs text-slate-400">
                                    @if ($transactpayPublicKeyHint)
                                        Current key: <span class="font-mono">{{ $transactpayPublicKeyHint }}</span>
                                    @else
                                        No key stored, using the <span class="font-mono">.env</span> fallback.
                                    @endif
                                </p>
                                @error('transactpay_public_key') <p class="field-error">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label for="transactpay_secret_key" class="field-label">Secret key</label>
                                <input id="transactpay_secret_key" type="password" name="transactpay_secret_key" value=""
                                       autocomplete="off" autocorrect="off" spellcheck="false"
                                       placeholder="{{ $transactpaySecretKeyHint ? 'Current: '.$transactpaySecretKeyHint.', paste to replace' : 'Not set, paste key' }}"
                                       class="field-input">
                                <p class="mt-1 text-xs text-slate-400">
                                    @if ($transactpaySecretKeyHint)
                                        Current key: <span class="font-mono">{{ $transactpaySecretKeyHint }}</span>
                                    @else
                                        No key stored, using the <span class="font-mono">.env</span> fallback.
                                    @endif
                                </p>
                                @error('transactpay_secret_key') <p class="field-error">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label for="transactpay_encryption_key" class="field-label">Encryption key</label>
                                <input id="transactpay_encryption_key" type="password" name="transactpay_encryption_key" value=""
                                       autocomplete="off" autocorrect="off" spellcheck="false"
                                       placeholder="{{ $transactpayEncryptionKeyHint ? 'Current: '.$transactpayEncryptionKeyHint.', paste to replace' : 'Not set, paste key' }}"
                                       class="field-input">
                                <p class="mt-1 flex items-start gap-1.5 text-xs text-amber-600">
                                    <x-icon.chart class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                    Change this in lockstep with the TransactPay dashboard, an out-of-sync
                                    encryption key breaks order creation for live payments.
                                </p>
                                <p class="mt-1 text-xs text-slate-400">
                                    @if ($transactpayEncryptionKeyHint)
                                        Current key: <span class="font-mono">{{ $transactpayEncryptionKeyHint }}</span>
                                    @else
                                        No key stored, using the <span class="font-mono">.env</span> fallback.
                                    @endif
                                </p>
                                @error('transactpay_encryption_key') <p class="field-error">{{ $message }}</p> @enderror
                            </div>

                            <button type="submit" form="test-transactpay-connection" class="btn-secondary">Test connection</button>
                        </div>
                    </div>

                    <div class="border-t border-slate-100"></div>

                    <div>
                        <h3 class="text-sm font-semibold text-slate-700">NOWPayments</h3>
                        <div class="mt-3 space-y-4">
                            <div>
                                <label for="nowpayments_api_key" class="field-label">API key</label>
                                <input id="nowpayments_api_key" type="password" name="nowpayments_api_key" value=""
                                       autocomplete="off" autocorrect="off" spellcheck="false"
                                       placeholder="{{ $nowpaymentsApiKeyHint ? 'Current: '.$nowpaymentsApiKeyHint.', paste to replace' : 'Not set, paste key' }}"
                                       class="field-input">
                                <p class="mt-1 text-xs text-slate-400">
                                    @if ($nowpaymentsApiKeyHint)
                                        Current key: <span class="font-mono">{{ $nowpaymentsApiKeyHint }}</span>
                                    @else
                                        No key stored, using the <span class="font-mono">.env</span> fallback.
                                    @endif
                                </p>
                                @error('nowpayments_api_key') <p class="field-error">{{ $message }}</p> @enderror
                            </div>

                            <div>
                                <label for="nowpayments_ipn_secret" class="field-label">IPN secret</label>
                                <input id="nowpayments_ipn_secret" type="password" name="nowpayments_ipn_secret" value=""
                                       autocomplete="off" autocorrect="off" spellcheck="false"
                                       placeholder="{{ $nowpaymentsIpnSecretHint ? 'Current: '.$nowpaymentsIpnSecretHint.', paste to replace' : 'Not set, paste key' }}"
                                       class="field-input">
                                <p class="mt-1 flex items-start gap-1.5 text-xs text-amber-600">
                                    <x-icon.chart class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                    Change this in lockstep with the NOWPayments dashboard's IPN settings, an
                                    out-of-sync secret breaks webhook signature verification for live payments.
                                </p>
                                <p class="mt-1 text-xs text-slate-400">
                                    @if ($nowpaymentsIpnSecretHint)
                                        Current key: <span class="font-mono">{{ $nowpaymentsIpnSecretHint }}</span>
                                    @else
                                        No key stored, using the <span class="font-mono">.env</span> fallback.
                                    @endif
                                </p>
                                @error('nowpayments_ipn_secret') <p class="field-error">{{ $message }}</p> @enderror
                            </div>

                            <button type="submit" form="test-nowpayments-connection" class="btn-secondary">Test connection</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Webhook URLs (not secret, copyable) -->
            <div class="accent-card fade-in">
                <h2 class="text-base font-semibold text-slate-900">Webhook URLs</h2>
                <p class="mt-1 text-sm text-slate-500">
                    Register these in each provider's dashboard so status updates reach us. Every webhook is
                    re-verified server-side before anything changes, the URL is not a secret.
                </p>
                <dl class="mt-4 space-y-3">
                    @foreach ($webhookUrls as $hook)
                        <div class="rounded-[var(--radius-control)] border border-slate-100 px-4 py-3 sm:flex sm:items-center sm:justify-between sm:gap-3">
                            <dt class="text-sm font-medium text-slate-700">{{ $hook['label'] }}</dt>
                            <dd class="mt-1.5 min-w-0 sm:mt-0 sm:max-w-[70%]">
                                <x-copyable :value="$hook['url']" text-class="font-mono text-xs text-slate-600" label="Copy webhook URL" />
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </div>

            <!-- Site -->
            <div class="accent-card fade-in">
                <h2 class="text-base font-semibold text-slate-900">General</h2>
                <div class="mt-4 max-w-md">
                    <label for="site_name" class="field-label">Site name</label>
                    <input id="site_name" type="text" name="site_name" value="{{ old('site_name', $siteName) }}" class="field-input">
                    @error('site_name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <!-- TikTok / Marketing -->
            <div class="accent-card fade-in">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-semibold text-slate-900">TikTok tracking</h2>
                    @if (old('tiktok_pixel_id', $tiktokPixelId) && $tiktokEventsTokenHint)
                        <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-medium text-emerald-700">Pixel + Events API active</span>
                    @elseif (old('tiktok_pixel_id', $tiktokPixelId))
                        <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-medium text-amber-700">Pixel only</span>
                    @else
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-500">Off</span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-slate-500">Track conversions two ways for reliability: the browser pixel plus the server-side Events API. Signups fire a deduplicated <span class="font-mono text-xs">CompleteRegistration</span> on both.</p>

                <div class="mt-4 max-w-md">
                    <label for="tiktok_pixel_id" class="field-label">TikTok Pixel ID</label>
                    <input id="tiktok_pixel_id" type="text" name="tiktok_pixel_id" value="{{ old('tiktok_pixel_id', $tiktokPixelId) }}" placeholder="e.g. D9U4U1BC77U9J4MAMM3G" class="field-input">
                    <p class="mt-1 text-xs text-slate-400">Paste your Pixel ID (or the whole pixel snippet, we'll pull the ID out). Loads on all customer-facing pages. Leave blank to disable both.</p>
                    @error('tiktok_pixel_id') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div class="mt-4 max-w-md">
                    <label for="tiktok_events_api_token" class="field-label">Events API access token</label>
                    <input id="tiktok_events_api_token" type="password" name="tiktok_events_api_token" value=""
                           autocomplete="off" autocorrect="off" spellcheck="false"
                           placeholder="{{ $tiktokEventsTokenHint ? 'Current: '.$tiktokEventsTokenHint.', paste to replace' : 'Not set, paste token' }}"
                           class="field-input">
                    <p class="mt-1 text-xs text-slate-400">
                        @if ($tiktokEventsTokenHint)
                            Current token: <span class="font-mono">{{ $tiktokEventsTokenHint }}</span>, stored encrypted. Paste a new one to replace, leave blank to keep.
                        @else
                            No token stored. Generate it in TikTok Events Manager → your pixel → Events API → Generate access token. Needs the Pixel ID above to send.
                        @endif
                    </p>
                    @error('tiktok_events_api_token') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <!-- Snapchat -->
            <div class="accent-card fade-in">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-semibold text-slate-900">Snapchat tracking</h2>
                    @if (old('snapchat_pixel_id', $snapchatPixelId))
                        <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-medium text-emerald-700">Pixel active</span>
                    @else
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-500">Off</span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-slate-500">The Snapchat browser pixel, loaded on all customer-facing pages. Fires <span class="font-mono text-xs">PAGE_VIEW</span> and passes the signed-in user's email for advanced matching.</p>

                <div class="mt-4 max-w-md">
                    <label for="snapchat_pixel_id" class="field-label">Snapchat Pixel ID</label>
                    <input id="snapchat_pixel_id" type="text" name="snapchat_pixel_id" value="{{ old('snapchat_pixel_id', $snapchatPixelId) }}" placeholder="e.g. 712dc1ce-5089-483d-b371-497dfe3cf21a" class="field-input">
                    <p class="mt-1 text-xs text-slate-400">Paste your Pixel ID (or the whole pixel snippet, we'll pull the ID out). Leave blank to disable.</p>
                    @error('snapchat_pixel_id') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="btn-primary">Save settings</button>
            </div>
        </form>

        {{-- Standalone (not nested in the form above, HTML forbids nested
             forms). Each "Test connection" button above targets one of these
             via its form="..." attribute. Read-only: never creates an order
             or a payment. --}}
        <form id="test-transactpay-connection" method="POST" action="{{ route('admin.settings.test-connection.transactpay') }}" class="hidden">
            @csrf
        </form>
        <form id="test-nowpayments-connection" method="POST" action="{{ route('admin.settings.test-connection.nowpayments') }}" class="hidden">
            @csrf
        </form>
    </div>
</x-layouts.admin>
