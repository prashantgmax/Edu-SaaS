<x-layouts.admin :title="__('admin.elections.title')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <h1 class="h4 mb-1">{{ __('admin.elections.title') }}</h1>
        @can('create', \App\Models\Election::class)
            <a href="{{ route('admin.elections.create') }}" class="btn btn-primary btn-sm">{{ __('admin.elections.create') }}</a>
        @endcan
    </div>
    <p class="text-secondary small">{{ $isSuperAdmin ? __('admin.elections.intro_super') : __('admin.elections.intro_officer') }}</p>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('admin.elections.code') }}</th>
                        <th scope="col">{{ __('admin.elections.name') }}</th>
                        <th scope="col">{{ __('admin.elections.status') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($elections as $election)
                        <tr>
                            <td class="font-monospace">{{ $election->code }}</td>
                            <td>{{ $election->localized('name') }}</td>
                            <td><span class="badge text-bg-light">{{ $election->status->label() }}</span></td>
                            <td class="text-end">
                                <a href="{{ route('admin.elections.show', $election) }}" class="btn btn-outline-secondary btn-sm">{{ __('admin.elections.view') }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center text-secondary py-4">
                                {{ $isSuperAdmin ? __('admin.elections.empty') : __('admin.elections.none_assigned') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $elections->links() }}</div>
</x-layouts.admin>
