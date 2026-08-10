@php
    $app = config('app.name');
    $policy = route('policy');
    $tg = config('support.telegram');
    $community = config('support.community');
    $faqs = [
        ['q' => 'What is '.$app.'?', 'a' => $app.' rents you a temporary phone number so you can receive an SMS verification code, without giving out your personal number. You pick a service and country, we get a number from our network, and the code appears live in your dashboard.'],
        ['q' => 'How does it work?', 'a' => 'Fund your wallet in Naira, choose the service you need a code for, and rent a number in one click. Keep the page open and the incoming code shows up automatically, then copy it into the app you are verifying.'],
        ['q' => 'What happens if no code arrives?', 'a' => 'If the number expires before a code is delivered, your wallet is refunded in full, automatically. You are never charged for a number that does not deliver.'],
        ['q' => 'How do I fund my wallet?', 'a' => 'You can top up by card, bank transfer, or crypto. Balances are held in your account and shown in Naira. Funds usually land within a minute of a successful payment.'],
        ['q' => 'Which services and countries are available?', 'a' => 'Thousands of services across many countries. Use the search on the dashboard to find the exact service you need; availability and price update live from our network.'],
        ['q' => 'How long do I have to receive a code?', 'a' => 'Each rental runs on a countdown shown next to the number. As long as a code arrives before the timer ends, it is delivered to your dashboard. If it does not, the rental is refunded.'],
        ['q' => 'Can I reuse a number?', 'a' => 'No. Numbers are temporary and intended for a single verification. Rent a new number each time you need a code.'],
        ['q' => 'Is my personal phone number ever exposed?', 'a' => 'No. You verify with the temporary number we provide, so your own number stays private.'],
        ['q' => 'What am I not allowed to use '.$app.' for?', 'a_html' => 'Anything fraudulent, deceptive, or illegal, including impersonation and accessing accounts you do not own or control. See our <a href="'.$policy.'" class="font-600 underline underline-offset-2">Anti-Fraud Policy</a> for the full list of prohibited uses.'],
        ['q' => 'How do I get support?', 'a_html' => 'Reach us on Telegram any time'.($tg ? ' via our <a href="'.e($tg).'" target="_blank" rel="noopener noreferrer" class="font-600 underline underline-offset-2">support channel</a>' : '').'.'.($community ? ' You can also join the <a href="'.e($community).'" target="_blank" rel="noopener noreferrer" class="font-600 underline underline-offset-2">community</a> for updates on new services and prices.' : '')],
    ];
@endphp

<div class="space-y-3" data-faq-group>
    @foreach ($faqs as $i => $faq)
        <details data-faq name="valusplus-faq" class="group rounded-2xl border border-pine/10 bg-cream/40 px-5 py-4 transition-colors open:bg-white open:border-pine/15" @if($i === 0) open @endif>
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-600 text-pine">
                {{ $faq['q'] }}
                <svg class="h-5 w-5 shrink-0 text-gold-deep transition-transform group-open:rotate-45" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 4v12M4 10h12" stroke-linecap="round"/></svg>
            </summary>
            <div class="mt-3 text-sm leading-relaxed text-muted [&_a]:text-gold-deep">{!! $faq['a_html'] ?? e($faq['a']) !!}</div>
        </details>
    @endforeach
</div>

{{-- Only one panel open at a time. The name= attribute does this natively in
     newer browsers; the script keeps it working everywhere else. --}}
<script>
  (function () {
    var items = document.querySelectorAll('details[data-faq][name="valusplus-faq"]');
    items.forEach(function (d) {
      d.addEventListener('toggle', function () {
        if (d.open) {
          items.forEach(function (o) { if (o !== d) { o.open = false; } });
        }
      });
    });
  })();
</script>
