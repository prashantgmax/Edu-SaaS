<x-layouts.admin :title="__('admin.roles.title')">
    <h1 class="h4 mb-1">{{ __('admin.roles.title') }}</h1>
    <p class="text-secondary small">{{ __('admin.roles.intro') }}</p>
    <div class="alert alert-light border small">{{ __('admin.roles.proposed_note') }}</div>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('admin.users.role') }}</th>
                        <th scope="col">{{ __('admin.roles.permissions') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($roles as $role)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $role->label() }}</div>
                                <div class="small text-secondary">{{ __('rbac.role_descriptions.'.$role->slug) }}</div>
                            </td>
                            <td class="small">
                                {{ $role->is_admin_role
                                    ? __('admin.roles.permissions_count', ['count' => $role->permissions_count, 'total' => $total])
                                    : __('admin.roles.ownership_based') }}
                            </td>
                            <td class="text-end">
                                @if ($role->is_admin_role)
                                    <a href="{{ route('admin.roles.edit', $role) }}" class="btn btn-outline-secondary btn-sm">{{ __('admin.common.edit') }}</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.admin>
