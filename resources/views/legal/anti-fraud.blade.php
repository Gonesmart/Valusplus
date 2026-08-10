<x-layouts.marketing
    title="Anti-Fraud Policy"
    heading="Anti-Fraud Policy"
    subtitle="{{ config('app.name') }} is a tool for legitimate verification. This policy explains what is not allowed, and what happens when it is broken."
    updated="{{ now()->format('F Y') }}">

    @php($app = config('app.name'))

    <p class="lead">{{ $app }} provides temporary numbers so people and businesses can verify accounts and services they own or are authorised to use. We have zero tolerance for fraud and abuse. This Anti-Fraud Policy forms part of our <a href="{{ route('terms') }}">Terms of Service</a>, and by using the Service you agree to it.</p>

    <h2>1. The core rule</h2>
    <p>Only use {{ $app }} to receive codes for accounts and services that <strong>you own or are clearly authorised to access</strong>. Using a number to gain access to, create, or control an account that is not yours, or to deceive another person or platform, is strictly prohibited.</p>

    <h2>2. Prohibited activities</h2>
    <p>You must not use the Service to do, attempt, or assist any of the following:</p>
    <ul>
        <li><strong>Fraud and deception</strong>, including scams, fake listings, payment fraud, or misrepresenting who you are.</li>
        <li><strong>Impersonation and identity theft</strong>, including pretending to be another person, business, or official body.</li>
        <li><strong>Unauthorised account access</strong>, including taking over, resetting, or verifying an account that belongs to someone else.</li>
        <li><strong>Phishing and social engineering</strong>, including tricking others into revealing codes, credentials, or personal data.</li>
        <li><strong>Bulk or automated abuse</strong>, including mass-creating fake accounts to violate another platform's rules, spam, or manipulate ratings, votes, or promotions.</li>
        <li><strong>Evading bans or verification controls</strong> that another service has put in place to protect its users.</li>
        <li><strong>Money laundering, terrorist financing, or sanctions evasion</strong>, or funding any of the above.</li>
        <li><strong>Trafficking in stolen or compromised data or accounts</strong>, or reselling numbers obtained through {{ $app }}.</li>
        <li><strong>Any activity that is illegal</strong> under the laws that apply to you or to {{ $app }}.</li>
    </ul>

    <h2>3. Monitoring and verification</h2>
    <p>We monitor for patterns of abuse and may, where we reasonably suspect a breach, pause activity on an account, decline a rental, or ask you to verify your identity or the legitimacy of your use before continuing. Providing false information during such a check is itself a breach of this policy.</p>

    <h2>4. Consequences of a breach</h2>
    <p>If we reasonably believe this policy has been breached, we may take any of the following steps, without notice where appropriate:</p>
    <ul>
        <li>Suspend or permanently close the account.</li>
        <li>Cancel in-progress rentals and decline future ones.</li>
        <li>Withhold refunds and forfeit any wallet balance connected to the abuse.</li>
        <li>Preserve relevant records and report the activity to payment providers, affected platforms, or law enforcement.</li>
    </ul>
    <p>The automatic refund for an undelivered code does not apply to rentals cancelled because of suspected fraud or abuse.</p>

    <h2>5. Payment fraud</h2>
    <p>Using stolen payment details, or filing dishonest chargebacks or disputes on legitimate purchases, is fraud. Accounts involved will be closed and the balance forfeited, and we may pursue recovery of any resulting loss.</p>

    <h2>6. Reporting abuse</h2>
    <p>If you believe a number from {{ $app }} has been used against you or your platform, please contact us so we can investigate and act. We cooperate with legitimate requests from affected services and law enforcement.</p>
    <p>
        @if (config('support.telegram'))
            Report abuse or ask a question via our <a href="{{ config('support.telegram') }}" target="_blank" rel="noopener noreferrer">support channel on Telegram</a>.
        @else
            Report abuse or ask a question through our support channel on Telegram.
        @endif
    </p>

    <h2>7. Changes to this policy</h2>
    <p>We may update this policy as risks and regulations change. The "last updated" date above reflects the current version, and continued use of the Service means you accept it.</p>
</x-layouts.marketing>
