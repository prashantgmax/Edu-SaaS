{{-- Digital membership card, SRS §5.1: logo, photograph, name, membership number, designation, institution, validity, QR verification URL. --}}
<x-layouts.member :title="__('cards.title')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3 d-print-none">
        <h1 class="h4 mb-0">{{ __('cards.title') }}</h1>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" data-print>{{ __('cards.print') }}</button>
            @if ($pdfAvailable)
                <a href="{{ route('member.card.pdf') }}" class="btn btn-primary btn-sm">{{ __('cards.download_pdf') }}</a>
            @endif
        </div>
    </div>

    @unless ($pdfAvailable)
        <p class="small text-secondary d-print-none">{{ __('cards.pdf_not_available') }}</p>
    @endunless

    <div class="card border-dark shadow-sm" style="max-width: 34rem;">
        <div class="card-header bg-dark text-white d-flex align-items-center gap-3">
            @if (\App\Support\Organization::logoUrl())
                <img src="{{ \App\Support\Organization::logoUrl() }}" alt="{{ __('cards.logo') }}" style="height: 3rem;">
            @else
                <span class="border border-light rounded px-2 py-1 small" role="img" aria-label="{{ __('cards.logo') }}">{{ \App\Support\Organization::shortName() }}</span>
            @endif
            <span class="fw-semibold">{{ \App\Support\Organization::name() }}</span>
        </div>
        <div class="card-body">
            <div class="d-flex flex-wrap gap-3">
                @if ($photo)
                    <img src="{{ route('member.application.documents.file', $photo) }}" alt="{{ __('cards.photo') }}" class="border rounded" style="width: 7rem; height: 8.5rem; object-fit: cover;">
                @endif
                <dl class="mb-0 flex-grow-1">
                    @foreach ($content as $field => $value)
                        <dt class="small text-secondary fw-normal">{{ __('cards.fields.'.$field) }}</dt>
                        <dd class="mb-1 fw-semibold">{{ $value }}</dd>
                    @endforeach
                </dl>
                <img src="{{ $qr }}" alt="{{ __('cards.qr') }}" style="width: 8rem; height: 8rem;">
            </div>
            <p class="small text-secondary text-break mt-3 mb-0">{{ __('cards.verify_at') }}: {{ $url }}</p>
        </div>
    </div>

    <p class="small text-secondary mt-3 d-print-none">{{ __('cards.live_note') }}</p>
</x-layouts.member>
