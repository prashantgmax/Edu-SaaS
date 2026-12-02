{{-- Membership card PDF (SRS §5.1). ENGLISH ONLY until C-08 (CardService::pdfAvailable refuses anything else). --}}
<x-layouts.pdf title="Membership card">
    <div style="width: 130mm; border: 1pt solid #212529; padding: 5mm;">
        <table style="margin-bottom: 4mm;">
            <tr>
                <td style="border: 0; width: 24mm;">
                    @if ($logo)
                        <img src="{{ $logo }}" style="height: 14mm;" alt="">
                    @else
                        <div style="border: 0.5pt solid #212529; padding: 3mm; text-align: center;">{{ \App\Support\Organization::shortName() }}</div>
                    @endif
                </td>
                <td style="border: 0; vertical-align: middle;"><strong>{{ $organization }}</strong></td>
            </tr>
        </table>
        <table>
            <tr>
                <td style="border: 0; width: 30mm;">
                    @if ($photo)
                        <img src="{{ $photo }}" style="width: 28mm;" alt="">
                    @endif
                </td>
                <td style="border: 0;">
                    @foreach ($card as $field => $value)
                        <div class="muted">{{ __('cards.fields.'.$field, [], 'en') }}</div>
                        <div style="margin-bottom: 2mm;"><strong>{{ $value }}</strong></div>
                    @endforeach
                </td>
                <td style="border: 0; width: 34mm;"><img src="{{ $qr }}" style="width: 32mm;" alt=""></td>
            </tr>
        </table>
        <div class="muted" style="word-wrap: break-word;">{{ __('cards.verify_at', [], 'en') }}: {{ $url }}</div>
    </div>
</x-layouts.pdf>
