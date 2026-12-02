@php
    $show = function (string $key, mixed $value, bool $decided): string {
        if ($value === null) {
            return __('elections.rules.undecided');
        }
        $text = (string) array_values(\App\Support\Elections\VoterLists::readableRules([$key => $value]))[0];

        return $decided ? $text : __('elections.rules.undecided_default', ['value' => $text]);
    };
@endphp

<x-layouts.admin :title="__('voters.title').' — '.$election->localized('name')">
    <div class="mb-3">
        <a href="{{ route('admin.elections.show', $election) }}" class="small">&larr; {{ $election->localized('name') }}</a>
        <h1 class="h4 mt-2 mb-1">{{ __('voters.title') }}</h1>
        <span class="badge text-bg-primary">{{ $election->status->label() }}</span>
        <p class="text-secondary small mt-2 mb-0">{{ __('voters.intro') }}</p>
    </div>

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">{{ __('voters.versions') }}</div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th scope="col">{{ __('voters.version') }}</th>
                                <th scope="col">{{ __('voters.status') }}</th>
                                <th scope="col">{{ __('voters.eligible') }}</th>
                                <th scope="col">{{ __('voters.excluded') }}</th>
                                <th scope="col">{{ __('voters.generated_at') }}</th>
                                <th scope="col" class="text-end">{{ __('admin.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($versions as $version)
                                <tr>
                                    <td>{{ $version->version_number }}{{ $version->parent_version_id ? ' ('.__('voters.amendment').')' : '' }}</td>
                                    <td><span @class(['badge', 'text-bg-success' => $version->status === 'frozen', 'text-bg-light border' => $version->status !== 'frozen'])>{{ __('voters.statuses.'.$version->status) }}</span></td>
                                    <td>{{ $version->eligible_count }}</td>
                                    <td>{{ $version->excluded_count }}</td>
                                    <td>{{ \App\Support\DateTimeDisplay::format($version->generated_at) }}</td>
                                    <td class="text-end"><a href="{{ route('admin.elections.voters.show', [$election, $version]) }}" class="btn btn-outline-primary btn-sm">{{ __('verification.open') }}</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-secondary py-4">{{ __('voters.none') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('voters.rules') }}</div>
                <div class="card-body small">
                    <dl class="mb-2">
                        @foreach ($rules as $key => $rule)
                            <dt class="fw-normal text-secondary">{{ __('elections.rules.'.$key) }}</dt>
                            <dd>{{ $show($key, $rule['value'], $rule['decided']) }}</dd>
                        @endforeach
                    </dl>
                    @can('manageRules', $election)
                        <a href="{{ route('admin.elections.rules.edit', $election) }}">{{ __('elections.rules.edit') }}</a>
                    @endcan
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">{{ __('voters.generate') }}</div>
                <div class="card-body small">
                    <p class="text-secondary">{{ __('voters.generate_intro') }}</p>
                    @if ($problem)
                        <div class="alert alert-warning">{{ __('voters.last_problem') }} {{ __($problem) }}</div>
                    @endif
                    @if ($running)
                        <div class="alert alert-info mb-0">{{ __('voters.running') }}</div>
                    @elseif ($blockers !== [])
                        <p class="fw-semibold mb-1">{{ __('voters.blocked') }}</p>
                        <ul class="mb-0">
                            @foreach ($blockers as $blocker)
                                <li>{{ __($blocker['key'], array_map(fn ($value) => __($value), $blocker['params'])) }}</li>
                            @endforeach
                        </ul>
                    @else
                        @can('generateVoters', $election)
                            <form method="POST" action="{{ route('admin.elections.voters.generate', $election) }}" data-confirm="{{ __('voters.generate_confirm') }}">
                                @csrf
                                <button type="submit" class="btn btn-primary btn-sm">{{ __('voters.generate') }}</button>
                            </form>
                        @endcan
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-layouts.admin>
