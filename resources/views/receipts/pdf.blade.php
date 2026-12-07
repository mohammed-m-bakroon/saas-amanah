@php
    use App\Support\Money;

    $align = $direction === 'rtl' ? 'right' : 'left';
    $opposite = $direction === 'rtl' ? 'left' : 'right';
    $rows = [
        __('Receipt number') => $donation->receiptCode(),
        __('Date') => $donation->paid_at->translatedFormat('j F Y'),
        __('Donor') => $donation->donor_name ?? __('Not given'),
        __('Email') => $donation->donor_email ?? __('Not given'),
        __('Campaign') => $campaign?->title,
        __('How often') => $donation->frequency->label(),
        __('Payment reference') => $donation->stripe_reference,
    ];
@endphp
{{-- FR-17 receipt, rendered by mPDF (ReceiptGenerator): tables and inline styles only, mPDF has no flexbox. --}}
<html lang="{{ app()->getLocale() }}" dir="{{ $direction }}">
<head>
    <meta charset="utf-8">
    <style>
        body { font-size: 11pt; color: #0f172a; }
        /* mPDF has no CSS variables: the site-deep and gold tokens of app.css, the same for every charity. */
        .band { background-color: #0f3d24; color: #ffffff; padding: 28px 40px; }
        .accent { background-color: #b45309; height: 5px; }
        .content { padding: 32px 40px; }
        .muted { color: #475569; }
        table.details { width: 100%; border-collapse: collapse; margin-top: 18px; }
        table.details td { padding: 9px 0; border-bottom: 1px solid #e2e8f0; text-align: {{ $align }}; }
        table.details td.label { width: 38%; color: #475569; }
        .total { margin-top: 26px; padding: 18px 20px; background-color: #f1f5f9; }
    </style>
</head>
<body>
    <div class="band">
        <table width="100%">
            <tr>
                <td style="text-align: {{ $align }};">
                    @if ($logo)
                        <img src="{{ $logo }}" height="56" style="margin-bottom: 8px;"><br>
                    @endif
                    <span style="font-size: 18pt; font-weight: bold;">{{ $tenant->name }}</span>
                </td>
                <td style="text-align: {{ $opposite }}; vertical-align: bottom;">
                    <span style="font-size: 14pt; font-weight: bold;">{{ __('Donation receipt') }}</span><br>
                    <span>{{ $donation->receiptCode() }}</span>
                </td>
            </tr>
        </table>
    </div>
    <div class="accent"></div>

    <div class="content" style="text-align: {{ $align }};">
        <p style="font-size: 13pt;">{{ __('Thank you for supporting :charity.', ['charity' => $tenant->name]) }}</p>

        <div class="total">
            <span class="muted">{{ __('Amount received') }}</span><br>
            {{-- bdo: amounts and links mix Arabic and Latin; mPDF's bidi would reorder their parts. --}}
            <span style="font-size: 20pt; font-weight: bold;"><bdo dir="ltr">{{ Money::format($donation->amount, $donation->currency) }}</bdo></span>
        </div>

        <table class="details">
            @foreach ($rows as $label => $value)
                <tr>
                    <td class="label">{{ $label }}</td>
                    <td>{{ $value }}</td>
                </tr>
            @endforeach
        </table>

        <p class="muted" style="margin-top: 30px; font-size: 9pt;">
            {{ __('This receipt was issued by :charity through :platform. The payment was made to :charity’s own account.', ['charity' => $tenant->name, 'platform' => config('app.name')]) }}
            <br><bdo dir="ltr">{{ $tenant->url() }}</bdo>
        </p>
    </div>
</body>
</html>
