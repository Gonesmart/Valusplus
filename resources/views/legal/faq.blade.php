@php
    $app = config('app.name');
    $faqs = [
        [
            'q' => 'What is '.$app.'?',
            'a' => $app.' rents you a temporary phone number so you can receive an SMS verification code, without giving out your personal number. You pick a service and country, we get a number from our network, and the code appears live in your dashboard.',
        ],
        [
            'q' => 'How does it work?',
            'a' => 'Fund your wallet in Naira, choose the service you need a code for, and rent a number in one click. Keep the page open and the incoming code shows up automatically, then copy it into the app you are verifying.',
        ],
        [
            'q' => 'What happens if no code arrives?',
            'a' => 'If the number expires before a code is delivered, your wallet is refunded in full, automatically. You are never charged for a number that does not deliver.',
        ],
        [
            'q' => 'How do I fund my wallet?',
            'a' => 'You can top up by card, bank transfer, or crypto. Balances are held in your account and shown in Naira. Funds usually land within a minute of a successful payment.',
        ],
        [
            'q' => 'Which services and countries are available?',
            'a' => 'Thousands of services across many countries. Use the search on the dashboard to find the exact service you need; availability and price update live from our network.',
        ],
        [
            'q' => 'How long do I have to receive a code?',
            'a' => 'Each rental runs on a countdown shown next to the number. As long as a code arrives before the timer ends, it is delivered to your dashboard. If it does not, the rental is refunded.',
        ],
        [
            'q' => 'Can I reuse a number?',
            'a' => 'No. Numbers are temporary and intended for a single verification. Rent a new number each time you need a code.',
        ],
        [
            'q' => 'Is my personal phone number ever exposed?',
            'a' => 'No. You verify with the temporary number we provide, so your own number stays private.',
        ],
        [
            'q' => 'What am I not allowed to use '.$app.' for?',
            'a' => 'Anything fraudulent, deceptive, or illegal, including impersonation and accessing accounts you do not own or control. See our Anti-Fraud Policy for the full list of prohibited uses.',
        ],
        [
            'q' => 'How do I get support?',
            'a' => 'Reach us on Telegram any time. You can also join the community channel for updates on new services and prices.',
        ],
    ];
@endphp

<x-layouts.marketing
    title="FAQ"
    heading="Frequently asked questions"
    :subtitle="'Everything you need to know about renting numbers, funding your wallet, and refunds on '.config('app.name').'.'">

    <div class="space-y-3">
        @foreach ($faqs as $i => $faq)
            <details class="group rounded-2xl border border-pine/10 bg-cream/40 px-5 py-4 [&_a]:text-gold-deep" @if($i === 0) open @endif>
                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-600 text-pine">
                    {{ $faq['q'] }}
                    <svg class="h-5 w-5 shrink-0 text-gold-deep transition-transform group-open:rotate-45" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 4v12M4 10h12" stroke-linecap="round"/></svg>
                </summary>
                <p class="mt-3 text-sm leading-relaxed text-muted">
                    @if (\Illuminate\Support\Str::contains($faq['a'], 'Anti-Fraud Policy'))
                        Anything fraudulent, deceptive, or illegal, including impersonation and accessing accounts you do not own or control. See our <a href="{{ route('policy') }}" class="font-600 underline underline-offset-2">Anti-Fraud Policy</a> for the full list of prohibited uses.
                    @elseif (\Illuminate\Support\Str::contains($faq['a'], 'Reach us on Telegram'))
                        Reach us on Telegram any time
                        @if (config('support.telegram')) via our <a href="{{ config('support.telegram') }}" target="_blank" rel="noopener noreferrer" class="font-600 underline underline-offset-2">support channel</a> @endif.
                        @if (config('support.community')) You can also join the <a href="{{ config('support.community') }}" target="_blank" rel="noopener noreferrer" class="font-600 underline underline-offset-2">community</a> for updates on new services and prices. @endif
                    @else
                        {{ $faq['a'] }}
                    @endif
                </p>
            </details>
        @endforeach
    </div>

    <div class="mt-8 rounded-2xl bg-pine px-6 py-5 text-cream">
        <p class="font-600">Still have a question?</p>
        <p class="mt-1 text-sm text-cream/70">
            We are happy to help.
            @if (config('support.telegram'))
                <a href="{{ config('support.telegram') }}" target="_blank" rel="noopener noreferrer" class="text-gold font-600 underline underline-offset-2">Message support on Telegram</a>.
            @else
                Reach out to our support team on Telegram.
            @endif
        </p>
    </div>
</x-layouts.marketing>
