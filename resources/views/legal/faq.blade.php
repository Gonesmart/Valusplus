<x-layouts.marketing
    title="FAQ"
    heading="Frequently asked questions"
    :subtitle="'Everything you need to know about verification numbers, travel eSIMs, the marketplace, and your Naira wallet on '.config('app.name').'.'">

    @include('partials.faq')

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
