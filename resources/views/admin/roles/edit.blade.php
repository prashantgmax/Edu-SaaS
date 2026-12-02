<x-layouts.admin :title="__('admin.roles.edit_title', ['role' => $role->label()])">
    <h1 class="h4 mb-1">{{ __('admin.roles.edit_title', ['role' => $role->label()]) }}</h1>
    <p class="text-secondary small">{{ __('rbac.role_descriptions.'.$role->slug) }}</p>

    @if ($role->slug === \App\Models\Role::SUPER_ADMIN)
        <div class="alert alert-info small">{{ __('admin.roles.super_admin_fixed') }}</div>
    @elseif (! $role->is_admin_role)
        <div class="alert alert-info small">{{ __('admin.roles.member_roles_note') }}</div>
    @endif

    <form method="POST" action="{{ route('admin.roles.update', $role) }}">
        @csrf
        @method('PUT')
        <fieldset @disabled(! $editable)>
            <div class="row g-3">
                @foreach ($groups as $group => $slugs)
                    <div class="col-md-6 col-xl-4">
                        <div class="card h-100 shadow-sm">
                            <div class="card-header bg-white fw-semibold small">{{ __('rbac.groups.'.$group) }}</div>
                            <div class="card-body py-2">
                                @foreach ($slugs as $slug)
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $slug }}"
                                               id="perm-{{ str_replace('.', '-', $slug) }}" @checked(in_array($slug, $granted, true))>
                                        <label class="form-check-label small" for="perm-{{ str_replace('.', '-', $slug) }}">
                                            {{ __('rbac.permissions.'.$slug) }}
                                            <span class="text-secondary font-monospace">({{ $slug }})</span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </fieldset>

        <div class="d-flex gap-2 mt-3">
            @if ($editable)
                <button type="submit" class="btn btn-primary">{{ __('admin.common.save') }}</button>
            @endif
            <a href="{{ route('admin.roles.index') }}" class="btn btn-outline-secondary">{{ __('admin.common.back') }}</a>
        </div>
    </form>
</x-layouts.admin>
