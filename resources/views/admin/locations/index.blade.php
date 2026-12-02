<x-layouts.admin :title="__('admin.locations.title')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ __('admin.locations.title') }}</h1>
            <p class="text-secondary small mb-0">{{ __('admin.locations.intro') }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.locations.import') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-upload me-1" aria-hidden="true"></i>{{ __('admin.locations.import_link') }}
            </a>
            @if ($childLevel !== null && $search === '')
                <a href="{{ route('admin.locations.create', array_filter(['parent' => $parent?->id])) }}" class="btn btn-primary btn-sm">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>{{ __('admin.locations.add.'.$childLevel) }}
                </a>
            @endif
        </div>
    </div>

    <form method="GET" action="{{ route('admin.locations.index') }}" class="d-flex flex-wrap gap-2 mb-3" role="search">
        <label for="q" class="visually-hidden">{{ __('admin.common.search') }}</label>
        <input id="q" name="q" type="search" maxlength="150" value="{{ $search }}" class="form-control form-control-sm" style="max-width: 20rem;"
               placeholder="{{ __('admin.locations.search_placeholder') }}">
        <button type="submit" class="btn btn-outline-secondary btn-sm">{{ __('admin.common.search') }}</button>
        @if ($search !== '')
            <a href="{{ route('admin.locations.index') }}" class="btn btn-link btn-sm">{{ __('admin.common.clear') }}</a>
        @endif
    </form>

    @if ($search !== '')
        <h2 class="h6">{{ __('admin.locations.search_results', ['q' => $search]) }}</h2>
    @else
        <nav aria-label="{{ __('admin.locations.title') }}">
            <ol class="breadcrumb small mb-2">
                <li @class(['breadcrumb-item', 'active' => $trail === []])>
                    @if ($trail === [])
                        {{ __('admin.locations.all_states') }}
                    @else
                        <a href="{{ route('admin.locations.index') }}">{{ __('admin.locations.all_states') }}</a>
                    @endif
                </li>
                @foreach ($trail as $crumb)
                    <li @class(['breadcrumb-item', 'active' => $loop->last]) @if ($loop->last) aria-current="page" @endif>
                        @if ($loop->last)
                            {{ $crumb->label() }}
                        @else
                            <a href="{{ route('admin.locations.index', ['parent' => $crumb->id]) }}">{{ $crumb->label() }}</a>
                        @endif
                    </li>
                @endforeach
            </ol>
        </nav>
    @endif

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('admin.locations.name') }}</th>
                        <th scope="col">{{ __('admin.locations.level') }}</th>
                        @if ($search !== '')
                            <th scope="col">{{ __('admin.locations.parent') }}</th>
                        @endif
                        <th scope="col" class="text-end">{{ __('admin.locations.children') }}</th>
                        <th scope="col">{{ __('admin.users.status') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($locations as $location)
                        <tr>
                            <td>
                                @if ($location->level === \App\Models\Location::LEVEL_PIN_CODE)
                                    <span class="font-monospace">{{ $location->code }}</span>
                                @else
                                    {{ $location->name_en }}
                                    @if ($location->name_hi)
                                        <span class="text-secondary" lang="hi">· {{ $location->name_hi }}</span>
                                    @endif
                                @endif
                            </td>
                            <td class="small">{{ __('admin.locations.levels.'.$location->level) }}</td>
                            @if ($search !== '')
                                <td class="small">
                                    {{ collect([$location->parent?->parent, $location->parent])->filter()->map(fn ($p) => $p->label())->implode(' › ') }}
                                </td>
                            @endif
                            <td class="text-end">{{ $location->level === \App\Models\Location::LEVEL_PIN_CODE ? '—' : $location->children_count }}</td>
                            <td>
                                <span @class(['badge', 'text-bg-success' => $location->is_active, 'text-bg-secondary' => ! $location->is_active])>
                                    {{ __($location->is_active ? 'admin.status.active' : 'admin.status.inactive') }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                    @if ($location->level !== \App\Models\Location::LEVEL_PIN_CODE)
                                        <a href="{{ route('admin.locations.index', ['parent' => $location->id]) }}" class="btn btn-outline-primary btn-sm">{{ __('admin.locations.open') }}</a>
                                        <a href="{{ route('admin.locations.edit', $location) }}" class="btn btn-outline-secondary btn-sm">{{ __('admin.common.edit') }}</a>
                                    @endif
                                    <form method="POST" action="{{ route('admin.locations.status', $location) }}">
                                        @csrf
                                        <input type="hidden" name="active" value="{{ $location->is_active ? 0 : 1 }}">
                                        <button type="submit" @class(['btn btn-sm', 'btn-outline-warning' => $location->is_active, 'btn-outline-success' => ! $location->is_active])>
                                            {{ __($location->is_active ? 'admin.common.deactivate' : 'admin.common.activate') }}
                                        </button>
                                    </form>
                                    @if ($location->level === \App\Models\Location::LEVEL_PIN_CODE || $location->children_count === 0)
                                        <form method="POST" action="{{ route('admin.locations.destroy', $location) }}" data-confirm="{{ __('admin.common.confirm_delete') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('admin.common.delete') }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $search !== '' ? 6 : 5 }}" class="text-center text-secondary py-4">{{ __('admin.locations.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $locations->links() }}</div>
</x-layouts.admin>
