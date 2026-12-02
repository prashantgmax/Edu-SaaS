{{-- Member dashboard, SRS §6: membership status and exactly the fourteen items. --}}
<x-layouts.member :title="__('common.dashboard')">
    <h1 class="h4 mb-3">{{ __('auth.member_dashboard.welcome', ['name' => $user->name]) }}</h1>

    @if ($user->mobile_verified_at === null)
        <div class="alert alert-warning" role="status">{{ __('auth.member_dashboard.mobile_unverified') }}</div>
    @endif

    @foreach ($toVote as $election)
        <div class="alert alert-primary d-flex flex-wrap justify-content-between align-items-center gap-2" role="status">
            <span>{{ __('voting.open_for_you', ['election' => $election->localized('name')]) }}</span>
            <a href="{{ route('member.voting.show', $election->code) }}" class="btn btn-primary btn-sm">{{ __('voting.vote_now') }}</a>
        </div>
    @endforeach

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <h2 class="h6">{{ __('membership.application.title') }}</h2>
            @if ($application === null)
                <p class="text-secondary">{{ __('membership.application.not_started') }}</p>
            @else
                <p class="mb-2">
                    {{ __('membership.application.status') }}:
                    <span class="badge text-bg-primary">{{ $application->status->label() }}</span>
                    @if ($application->membership_id)
                        · {{ __('verification.membership_id') }}: <span class="font-monospace">{{ $application->membership_id }}</span>
                    @elseif ($application->registration_reference)
                        · {{ __('membership.application.reference') }}: <span class="font-monospace">{{ $application->registration_reference }}</span>
                    @endif
                </p>
            @endif
            <a href="{{ route('member.application.show') }}" class="btn btn-primary btn-sm">
                {{ $application === null ? __('membership.application.start') : __('membership.application.title') }}
            </a>
        </div>
    </div>

    <nav aria-label="{{ __('common.dashboard') }}">
        <ul class="row g-3 list-unstyled mb-0">
            @foreach (\App\Support\MemberMenu::items() as $item)
                <li class="col-6 col-md-4 col-xl-3">
                    <a href="{{ route($item['route']) }}" class="card shadow-sm h-100 text-decoration-none text-center">
                        <span class="card-body d-flex flex-column align-items-center gap-2">
                            <i class="bi bi-{{ $item['icon'] }} fs-3 text-primary" aria-hidden="true"></i>
                            <span class="text-body">{{ $item['label'] }}</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>
</x-layouts.member>
