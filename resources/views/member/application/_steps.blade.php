{{-- Step indicator for the Draft application (SRS §4.2 workflow). --}}
@php
    $steps = [
        'personal' => route('member.application.personal'),
        'documents' => route('member.application.documents'),
        'plan' => route('member.application.plan'),
        'review' => route('member.application.review'),
    ];
@endphp
<nav aria-label="{{ __('membership.application.title') }}" class="mb-4">
    <ol class="nav nav-pills small flex-wrap gap-1">
        @foreach ($steps as $key => $url)
            <li class="nav-item">
                <a href="{{ $url }}" @class(['nav-link py-1 px-2', 'active' => $current === $key]) @if ($current === $key) aria-current="step" @endif>
                    {{ $loop->iteration }}. {{ __('membership.application.steps.'.$key) }}
                </a>
            </li>
        @endforeach
    </ol>
</nav>
