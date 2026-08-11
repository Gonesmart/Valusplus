@php
    $app = config('app.name');
    $policy = route('policy');
    $tg = config('support.telegram');
    $community = config('support.community');
    $faqs = [
        ['q' => 'What is '.$app.'?', 'a' => $app.' is one platform with three products on a single Naira wallet: SMS verification numbers, travel eSIM data plans, and a vetted digital marketplace. Fund your wallet once, then use any of them.'],
        ['q' => 'How does SMS verification work?', 'a' => 'Choose the service you need a code for and rent a temporary number in one click. Keep the page open and the incoming code appears live in your dashboard, then copy it into the app you are verifying, without ever exposing your own number.'],
        ['q' => 'What happens if a number or eSIM does not deliver?', 'a' => 'If a rented number expires before a code arrives, or an eSIM fails to provision, your wallet is refunded in full, automatically. You are never charged for something that does not deliver.'],
        ['q' => 'How do eSIMs work?', 'a' => 'Pick a destination and data plan, pay from your wallet, and install the eSIM by scanning a QR code, usually within minutes. No physical SIM and no roaming bills. Your plan, data usage, and installation details live in "My eSIMs".'],
        ['q' => 'What is the Digital Marketplace?', 'a_html' => 'A marketplace where vetted vendors sell digital products they are authorised to resell. Every order is delivered instantly and covered by 48-hour buyer protection. If something is wrong, you can open a dispute. Vendors are manually approved and must attest they own what they list, see our <a href="'.$policy.'" class="font-600 underline underline-offset-2">Anti-Fraud Policy</a>.'],
        ['q' => 'How do I fund my wallet?', 'a' => 'Top up by card, bank transfer, or crypto. Your balance is held in your account, shown in Naira, and works across all three products. Funds usually land within a minute of a successful payment.'],
        ['q' => 'Which services and countries are available?', 'a' => 'Thousands of verification services and eSIM destinations across 100+ countries. Use the search on each storefront to find exactly what you need; availability and prices update live.'],
        ['q' => 'Is my personal phone number ever exposed?', 'a' => 'No. You verify with the temporary number we provide, so your own number stays private. Marketplace credentials you purchase are encrypted at rest and only visible to you.'],
        ['q' => 'What am I not allowed to use '.$app.' for?', 'a_html' => 'Anything fraudulent, deceptive, or illegal, including impersonation, accessing accounts you do not own, or reselling goods you are not authorised to sell. See our <a href="'.$policy.'" class="font-600 underline underline-offset-2">Anti-Fraud Policy</a> for the full list of prohibited uses.'],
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
