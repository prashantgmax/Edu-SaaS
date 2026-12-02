<x-layouts.member :title="__('membership.application.title')">
    <h1 class="h4 mb-1">{{ __('membership.application.title') }}</h1>

    @if ($member === null)
        <p class="text-secondary">{{ __('membership.application.intro') }}</p>
        <div class="card shadow-sm">
            <div class="card-body">
                <p>{{ __('membership.application.not_started') }}</p>
                <form method="POST" action="{{ route('member.application.start') }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">{{ __('membership.application.start') }}</button>
                </form>
            </div>
        </div>
    @else
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">{{ __('membership.application.status') }}</dt>
                    <dd class="col-sm-8"><span class="badge text-bg-primary">{{ $member->status->label() }}</span></dd>
                    @if ($member->registration_reference)
                        <dt class="col-sm-4">{{ __('membership.application.reference') }}</dt>
                        <dd class="col-sm-8 font-monospace">{{ $member->registration_reference }}</dd>
                    @endif
                    @if ($member->submitted_at)
                        <dt class="col-sm-4">{{ __('membership.application.submitted_on') }}</dt>
                        <dd class="col-sm-8">{{ \App\Support\DateTimeDisplay::format($member->submitted_at) }}</dd>
                    @endif
                    @if ($membership)
                        <dt class="col-sm-4">{{ __('verification.membership_id') }}</dt>
                        <dd class="col-sm-8 font-monospace">{{ $member->membership_id }}</dd>
                        <dt class="col-sm-4">{{ __('verification.valid_from') }}</dt>
                        <dd class="col-sm-8">{{ $membership->starts_on->format((string) config('eams.formats.date', 'd-m-Y')) }}</dd>
                        <dt class="col-sm-4">{{ __('verification.valid_until') }}</dt>
                        <dd class="col-sm-8">{{ $membership->expires_on?->format((string) config('eams.formats.date', 'd-m-Y')) ?? __('verification.no_expiry') }}</dd>
                    @endif
                    @if ($rejectionReason)
                        <dt class="col-sm-4">{{ __('verification.reason') }}</dt>
                        <dd class="col-sm-8">{{ $rejectionReason }}</dd>
                    @endif
                </dl>
                <p class="text-secondary small mt-3 mb-0">{{ __('membership.application.status_notes.'.$member->status->value) }}</p>
            </div>
        </div>

        @if ($member->isDraft())
            @if ($blockers !== [])
                <div class="card shadow-sm mb-3">
                    <div class="card-header bg-white fw-semibold">{{ __('membership.checklist.title') }}</div>
                    <ul class="list-group list-group-flush small">
                        @foreach ($blockers as $key)
                            <li class="list-group-item">{{ __($key) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <a href="{{ route('member.application.personal') }}" class="btn btn-primary">{{ __('membership.application.continue') }}</a>
        @endif
    @endif
</x-layouts.member>
