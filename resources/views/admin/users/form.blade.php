@php($editing = $target !== null)

<x-layouts.admin :title="$editing ? __('admin.users.edit_title') : __('admin.users.create')">
    <h1 class="h4 mb-3">{{ $editing ? __('admin.users.edit_title') : __('admin.users.create') }}</h1>

    <div class="card shadow-sm" style="max-width: 40rem;">
        <div class="card-body">
            @unless ($editing)
                <div class="alert alert-info small">{{ __('admin.users.setup_hint') }}</div>
            @endunless

            <form method="POST" action="{{ $editing ? route('admin.users.update', $target) : route('admin.users.store') }}" novalidate>
                @csrf
                @if ($editing)
                    @method('PUT')
                @endif

                <div class="mb-3">
                    <label for="name" class="form-label">{{ __('admin.users.name') }}</label>
                    <input id="name" name="name" type="text" maxlength="150" required value="{{ old('name', $target?->name) }}"
                           @class(['form-control', 'is-invalid' => $errors->has('name')])>
                    <x-field-error name="name" />
                </div>

                <div class="mb-3">
                    <label for="email" class="form-label">{{ __('admin.users.email') }}</label>
                    @if ($editing)
                        <input id="email" type="email" class="form-control" value="{{ $target->email }}" disabled aria-describedby="email-help">
                        <div id="email-help" class="form-text">{{ __('admin.users.email_fixed') }}</div>
                    @else
                        <input id="email" name="email" type="email" maxlength="255" required value="{{ old('email') }}"
                               @class(['form-control', 'is-invalid' => $errors->has('email')])>
                        <x-field-error name="email" />
                    @endif
                </div>

                <div class="mb-3">
                    <label for="mobile" class="form-label">{{ __('admin.users.mobile') }}</label>
                    <input id="mobile" name="mobile" type="tel" maxlength="20" value="{{ old('mobile', $target?->mobile) }}"
                           @class(['form-control', 'is-invalid' => $errors->has('mobile')])>
                    <x-field-error name="mobile" />
                </div>

                <div class="mb-4">
                    <label for="role" class="form-label">{{ __('admin.users.role') }}</label>
                    <select id="role" name="role" required @class(['form-select', 'is-invalid' => $errors->has('role')])>
                        @foreach ($roles as $role)
                            <option value="{{ $role->slug }}" @selected(old('role', $target?->role?->slug) === $role->slug)>{{ $role->label() }}</option>
                        @endforeach
                    </select>
                    <x-field-error name="role" />
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">{{ __('admin.common.save') }}</button>
                    <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary">{{ __('admin.common.cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
</x-layouts.admin>
