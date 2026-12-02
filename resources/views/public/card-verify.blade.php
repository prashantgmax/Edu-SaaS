<x-layouts.public :title="__('cards.verify.title')" :noindex="true">
    <div class="container" style="max-width: 34rem;">
        <h1 class="h4 mb-3">{{ __('cards.verify.title') }}</h1>

        <div @class(['alert', 'alert-success' => $verification->isValid(), 'alert-danger' => ! $verification->isValid()]) role="status">
            {{ __('cards.verify.'.$verification->result) }}
        </div>

        @if ($verification->fields !== [])
            <div class="card shadow-sm">
                <div class="card-body">
                    <dl class="row mb-0">
                        @foreach ($verification->fields as $field => $value)
                            <dt class="col-sm-5">{{ __('cards.fields.'.$field) }}</dt>
                            <dd class="col-sm-7">{{ $value }}</dd>
                        @endforeach
                    </dl>
                </div>
            </div>
        @endif

        <p class="small text-secondary mt-3">{{ __('cards.verify.checked_at', ['time' => \App\Support\DateTimeDisplay::format(now())]) }}</p>
    </div>
</x-layouts.public>
