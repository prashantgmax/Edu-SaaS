@php($editing = $option !== null)
@php($heading = __($editing ? 'admin.masters.edit_title' : 'admin.masters.create_title', ['type' => __('admin.masters.types.'.$type)]))

<x-layouts.admin :title="$heading">
    <h1 class="h4 mb-3">{{ $heading }}</h1>

    <div class="card shadow-sm" style="max-width: 40rem;">
        <div class="card-body">
            <form method="POST" action="{{ $editing ? route('admin.masters.update', $option) : route('admin.masters.store', $type) }}" novalidate>
                @csrf
                @if ($editing)
                    @method('PUT')
                @endif

                <div class="mb-3">
                    <label for="code" class="form-label">{{ __('admin.masters.code') }}</label>
                    @if ($editing)
                        <input id="code" type="text" class="form-control font-monospace" value="{{ $option->code }}" disabled aria-describedby="code-help">
                        <div id="code-help" class="form-text">{{ __('admin.masters.code_fixed') }}</div>
                    @else
                        <input id="code" name="code" type="text" maxlength="60" required value="{{ old('code') }}" aria-describedby="code-help"
                               @class(['form-control font-monospace', 'is-invalid' => $errors->has('code')])>
                        <div id="code-help" class="form-text">{{ __('admin.masters.code_help') }}</div>
                        <x-field-error name="code" />
                    @endif
                </div>

                <div class="mb-3">
                    <label for="name_en" class="form-label">{{ __('admin.masters.name_en') }}</label>
                    <input id="name_en" name="name_en" type="text" maxlength="150" required value="{{ old('name_en', $option?->name_en) }}"
                           @class(['form-control', 'is-invalid' => $errors->has('name_en')])>
                    <x-field-error name="name_en" />
                </div>

                <div class="mb-3">
                    <label for="name_hi" class="form-label">{{ __('admin.masters.name_hi') }}</label>
                    <input id="name_hi" name="name_hi" type="text" maxlength="150" required lang="hi" value="{{ old('name_hi', $option?->name_hi) }}"
                           @class(['form-control', 'is-invalid' => $errors->has('name_hi')])>
                    <x-field-error name="name_hi" />
                </div>

                <div class="mb-4">
                    <label for="sort_order" class="form-label">{{ __('admin.common.sort_order') }}</label>
                    <input id="sort_order" name="sort_order" type="number" min="0" max="65535" step="1" value="{{ old('sort_order', $option?->sort_order ?? 0) }}"
                           @class(['form-control', 'is-invalid' => $errors->has('sort_order')]) style="max-width: 10rem;">
                    <x-field-error name="sort_order" />
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">{{ __('admin.common.save') }}</button>
                    <a href="{{ route('admin.masters.index', ['type' => $type]) }}" class="btn btn-outline-secondary">{{ __('admin.common.cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
</x-layouts.admin>
