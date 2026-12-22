{{-- Rendered by App\Services\Quotes\QuotePdf. mPDF knows only simple CSS, hence the tables for layout. --}}
@php
    use App\Enums\QuoteStatus;
    use App\Support\Bidi;
    use App\Support\Money;

    $money = fn (int $cents) => Bidi::ltr(number_format($cents / 100, 2));
    $day = fn ($date) => $date->translatedFormat('j F Y');
    $label = fn (string $key) => __("messages.pdf.{$key}");

    $setup = app(App\Support\Setup::class);
    $currency = $setup->setting('currency');
    $isDraft = in_array($quote->status, [QuoteStatus::Draft, QuoteStatus::PendingApproval], true);
    [$start, $end] = app()->getLocale() === 'ar' ? ['right', 'left'] : ['left', 'right'];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $label('quote') }} {{ $quote->number }}</title>
    {{-- The colours of the identity (resources/css/kit.css): plum for this project, emerald for actions. --}}
    <style>
        body { font-size: 10pt; color: #10251f; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: {{ $start }}; line-height: 1.65; }
        .end { text-align: {{ $end }}; }
        .soft { color: #52675f; }
        .small { font-size: 9pt; }
        .seller { font-size: 13pt; font-weight: bold; }
        .title { font-size: 24pt; font-weight: bold; color: #7b2d55; line-height: 1.5; }
        .stamp { background-color: #f3e4ec; color: #7b2d55; font-weight: bold; }
        .bar td { height: 2.2mm; font-size: 1pt; line-height: 1; padding: 0; }
        .items th { background-color: #edf2ef; color: #52675f; padding: 2.2mm 2.5mm; font-size: 9pt; }
        .items td { padding: 2.4mm 2.5mm; border-bottom: 0.2mm solid #c9d6d0; }
        .totals td { padding: 1.5mm 2.5mm; }
        .totals .grand td { background-color: #7b2d55; color: #ffffff; font-size: 13pt; font-weight: bold; padding: 2.6mm 2.5mm; }
    </style>
</head>
<body>
    @if ($isDraft)
        <watermarktext content="{{ $label('draft') }}" alpha="0.06" />
    @endif

    <htmlpagefooter name="footer">
        <table class="small soft"><tr>
            <td>{{ Bidi::text($setup->setting('seller.name')) }}</td>
            <td class="end">{{ Bidi::ltr($quote->number) }} &nbsp; {{ $label('page') }} {{ Bidi::ltr('{PAGENO} / {nbpg}') }}</td>
        </tr></table>
    </htmlpagefooter>
    <sethtmlpagefooter name="footer" value="on" />

    <table>
        <tr>
            <td style="width: 13mm; padding-top: 1mm">
                {{-- The mark: an F cut from three pieces of one bar --}}
                <svg viewBox="0 0 40 48" width="9mm" height="10.8mm">
                    <rect x="0" y="0" width="11" height="48" fill="#7b2d55"/><rect x="13" y="0" width="27" height="11" fill="#7b2d55"/><rect x="13" y="19" width="18" height="11" fill="#0b6350"/>
                </svg>
            </td>
            <td>
                <div class="seller">{{ Bidi::text($setup->setting('seller.name')) }}</div>
                <div class="soft small">{{ Bidi::text($setup->setting('seller.details')) }}</div>
            </td>
            <td class="end">
                <div class="title">{{ $label('quote') }}</div>
                <div>{{ Bidi::ltr($quote->number) }}</div>
                @if ($isDraft)
                    <div><span class="stamp">&nbsp; {{ $label('draft') }} &nbsp;</span></div>
                @endif
            </td>
        </tr>
    </table>

    {{-- One bar, two saw cuts --}}
    <table class="bar" style="margin: 5mm 0 7mm">
        <tr>
            <td style="width: 62%; background-color: #7b2d55">&nbsp;</td><td style="width: 1.1mm"></td>
            <td style="width: 24%; background-color: #0b6350">&nbsp;</td><td style="width: 1.1mm"></td>
            <td style="background-color: #c9d6d0">&nbsp;</td>
        </tr>
    </table>

    <table style="margin-bottom: 8mm">
        <tr>
            <td style="width: 46%">
                <div class="soft small">{{ $label('prepared_for') }}</div>
                <div style="font-size: 12pt; font-weight: bold">{{ Bidi::text($quote->company->name) }}</div>
                @if ($quote->deal->contact) <div>{{ Bidi::text($quote->deal->contact->name) }}</div> @endif
                @if ($quote->company->city) <div>{{ Bidi::text($quote->company->city) }}</div> @endif
                @if ($quote->company->email) <div>{{ $quote->company->email }}</div> @endif
            </td>
            <td style="width: 27%">
                <div class="soft small">{{ $label('contact') }}</div>
                <div>{{ Bidi::text($quote->creator->name) }}</div>
                <div class="small">{{ $quote->creator->email }}</div>
            </td>
            <td class="end">
                <div class="soft small">{{ $label('date') }}</div>
                <div>{{ $day($quote->sent_at ?? $quote->created_at) }}</div>
                @if ($quote->valid_until)
                    <div class="soft small">{{ $label('valid_until') }}</div>
                    <div>{{ $day($quote->valid_until) }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>{{ $label('description') }}</th>
                <th class="end">{{ $label('quantity') }}</th>
                <th class="end">{{ $label('unit_price') }}</th>
                <th class="end">{{ $label('amount') }}@if ($currency) ({{ Bidi::text($currency) }})@endif</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($quote->items as $item)
                <tr>
                    <td style="width: 52%">{{ Bidi::text($item->description) }}</td>
                    <td class="end">{{ Bidi::ltr(number_format($item->quantity)) }}</td>
                    <td class="end">{{ $money($item->unit_price) }}</td>
                    <td class="end">{{ $money($item->line_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table style="margin-top: 5mm; page-break-inside: avoid">
        <tr>
            <td style="width: 52%; padding-{{ $end }}: 8mm">
                @if ($quote->notes)
                    <div class="soft small">{{ $label('notes') }}</div>
                    @foreach (preg_split('/\R/u', $quote->notes) as $line)
                        <div>{{ Bidi::text($line) }}</div>
                    @endforeach
                @endif
            </td>
            <td>
                <table class="totals">
                    <tr><td>{{ $label('subtotal') }}</td><td class="end">{{ $money($quote->subtotal) }}</td></tr>
                    @if ($quote->discount_bp)
                        <tr><td>{{ $label('discount') }} {{ Bidi::ltr(Money::format($quote->discount_bp).'%') }}</td><td class="end">{{ $money(-$quote->discount_amount) }}</td></tr>
                    @endif
                    @if ($quote->tax_bp)
                        <tr><td>{{ $label('tax') }} {{ Bidi::ltr(Money::format($quote->tax_bp).'%') }}</td><td class="end">{{ $money($quote->tax_amount) }}</td></tr>
                    @endif
                    <tr class="grand"><td>{{ $label('total') }}@if ($currency) ({{ Bidi::text($currency) }})@endif</td><td class="end">{{ $money($quote->total) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
