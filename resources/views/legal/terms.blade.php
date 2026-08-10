<x-layouts.marketing
    title="Terms of Service"
    heading="Terms of Service"
    subtitle="The rules for using {{ config('app.name') }}. Please read them before you create an account or fund your wallet."
    updated="{{ now()->format('F Y') }}">

    @php($app = config('app.name'))

    <p class="lead">These Terms of Service ("Terms") govern your access to and use of {{ $app }} (the "Service"). By creating an account, funding your wallet, or renting a number, you agree to these Terms. If you do not agree, do not use the Service.</p>

    <h2>1. What we provide</h2>
    <p>{{ $app }} lets you rent a temporary phone number to receive a one-time SMS verification code. We resell access to numbers from upstream networks; we do not own the underlying numbers and cannot guarantee that any particular service, country, or number is available at any given time.</p>

    <h2>2. Eligibility and your account</h2>
    <ul>
        <li>You must be at least 18 years old and legally able to enter into these Terms.</li>
        <li>You agree to provide accurate account information and to keep your login credentials secure.</li>
        <li>You are responsible for all activity that happens under your account.</li>
        <li>One person or business should maintain one account, unless we agree otherwise in writing.</li>
    </ul>

    <h2>3. Wallet, pricing and payments</h2>
    <ul>
        <li>Your wallet balance is stored in your account and shown in Naira. Prices are set by us and can change at any time as upstream costs and exchange rates move.</li>
        <li>Funds added to your wallet are for purchasing numbers on the Service. They are not a deposit account, earn no interest, and cannot be withdrawn as cash or transferred to another user.</li>
        <li>Payments are processed by third-party providers. You agree not to initiate fraudulent chargebacks or disputes on legitimate purchases.</li>
    </ul>

    <h2>4. Rentals and refunds</h2>
    <ul>
        <li>When you rent a number, the price is debited from your wallet and the number is shown with a countdown.</li>
        <li>If no verification code is delivered before the number expires, your wallet is refunded in full, automatically.</li>
        <li>Once a code is delivered to your dashboard, the rental is considered complete and is not refundable.</li>
    </ul>

    <h2>5. Acceptable use</h2>
    <p>You may use the Service only for lawful verification of accounts and services that you own or are authorised to access. You must not use the Service for fraud, impersonation, harassment, spam, or any illegal purpose. Prohibited activity is described in detail in our <a href="{{ route('policy') }}">Anti-Fraud Policy</a>, which forms part of these Terms.</p>

    <h2>6. Service availability</h2>
    <p>We work to keep the Service available and reliable, but we provide it on an "as is" and "as available" basis. We do not guarantee that a specific service or country will be in stock, that any code will be delivered, or that the Service will be uninterrupted or error-free. Our responsibility for a rental that does not deliver is limited to the automatic refund described above.</p>

    <h2>7. Suspension and termination</h2>
    <p>We may suspend or close an account, withhold a rental, or refuse service if we reasonably believe these Terms or the Anti-Fraud Policy have been breached, or if required to prevent fraud or comply with the law. Where abuse is involved, we may forfeit the wallet balance connected to that abuse.</p>

    <h2>8. Limitation of liability</h2>
    <p>To the fullest extent permitted by law, {{ $app }} is not liable for any indirect, incidental, or consequential loss, or for any loss arising from your use of a number to verify an account you were not entitled to access. Our total liability for any claim relating to a rental is limited to the amount you paid for that rental.</p>

    <h2>9. Changes to these Terms</h2>
    <p>We may update these Terms from time to time. The "last updated" date above reflects the current version. Continuing to use the Service after a change means you accept the updated Terms.</p>

    <h2>10. Governing law</h2>
    <p>These Terms are governed by the laws of the Federal Republic of Nigeria, without regard to conflict-of-law rules.</p>

    <h2>11. Contact</h2>
    <p>Questions about these Terms? Reach us on Telegram
        @if (config('support.telegram'))
            at our <a href="{{ config('support.telegram') }}" target="_blank" rel="noopener noreferrer">support channel</a>.
        @else
            through our support channel.
        @endif
    </p>
</x-layouts.marketing>
