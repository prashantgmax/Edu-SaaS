<x-layouts.admin :title="__('admin.users.title')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ __('admin.users.title') }}</h1>
            <p class="text-secondary small mb-0">{{ __('admin.users.intro') }}</p>
        </div>
        <a href="{{ route('admin.users.create') }}" class="btn btn-primary btn-sm">
            <i class="bi bi-person-plus me-1" aria-hidden="true"></i>{{ __('admin.users.create') }}
        </a>
    </div>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('admin.users.name') }}</th>
                        <th scope="col">{{ __('admin.users.email') }}</th>
                        <th scope="col">{{ __('admin.users.role') }}</th>
                        <th scope="col">{{ __('admin.users.status') }}</th>
                        <th scope="col">{{ __('admin.users.last_login') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $admin)
                        <tr>
                            <td>
                                {{ $admin->name }}
                                @if ($admin->is(auth('admin')->user()))
                                    <span class="badge text-bg-light">{{ __('admin.common.you') }}</span>
                                @endif
                            </td>
                            <td>{{ $admin->email }}</td>
                            <td>{{ $admin->role?->label() }}</td>
                            <td>
                                <span @class(['badge', 'text-bg-success' => $admin->isActive(), 'text-bg-secondary' => ! $admin->isActive()])>
                                    {{ __('admin.status.'.$admin->account_status) }}
                                </span>
                            </td>
                            <td class="small">{{ $admin->last_login_at ? \App\Support\DateTimeDisplay::format($admin->last_login_at) : __('admin.common.never') }}</td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                    <a href="{{ route('admin.users.edit', $admin) }}" class="btn btn-outline-secondary btn-sm">{{ __('admin.common.edit') }}</a>
                                    @if ($admin->isActive())
                                        <form method="POST" action="{{ route('admin.users.deactivate', $admin) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('admin.users.deactivate') }}</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('admin.users.reactivate', $admin) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-success btn-sm">{{ __('admin.users.reactivate') }}</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.users.reset-mfa', $admin) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-secondary btn-sm" title="{{ __('admin.users.reset_mfa_help') }}">{{ __('admin.users.reset_mfa') }}</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">{{ __('admin.users.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $users->links() }}</div>
</x-layouts.admin>
