@php($editing = $location !== null)
@php($levelLabel = __('admin.locations.levels.'.$level))
@php($heading = $editing ? __('admin.locations.edit_title', ['level' => $levelLabel]) : __('admin.locations.add.'.$level))
@php($backParams = array_filter(['parent' => $editing ? $location->parent_id : $parent?->id]))

<x-layouts.admin :title="$heading">
    <h1 class="h4 mb-1">{{ $heading }}</h1>
    @if ($parent !== null)
        <p class="text-secondary small">
            {{ __('admin.locations.parent') }}:
            {{ collect($parent->ancestry())->map(fn ($p) => $p->label())->implode(' › ') }}
        </p>
    @endif

    <div class="card shadow-sm" style="max-width: 40rem;">
        <div class="card-body">
            <form method="POST" action="{{ $editing ? route('admin.locations.update', $location) : route('admin.locations.store') }}" novalidate>
                @csrf
                @if ($editing)
                    @method('PUT')
                @elseif ($parent !== null)
                    <input type="hidden" name="parent_id" value="{{ $parent->id }}">
                @endif

                @if ($level === \App\Models\Location::LEVEL_PIN_CODE)
                    <div class="mb-4">
                        <label for="pin_code" class="form-label">{{ __('admin.locations.pin_code') }}</label>
                        <input id="pin_code" name="pin_code" type="text" inputmode="numeric" maxlength="6" required value="{{ old('pin_code') }}"
                               aria-describedby="pin-help" @class(['form-control font-monospace', 'is-invalid' => $errors->has('pin_code')]) style="max-width: 10rem;">
                        <div id="pin-help" class="form-text">{{ __('admin.locations.pin_fixed_note') }}</div>
                        <x-field-error name="pin_code" />
                    </div>
                @else
                    <div class="mb-3">
                        <label for="name_en" class="form-label">{{ __('admin.locations.name_en') }}</label>
                        <input id="name_en" name="name_en" type="text" maxlength="150" required value="{{ old('name_en', $location?->name_en) }}"
                               @class(['form-control', 'is-invalid' => $errors->has('name_en')])>
                        <x-field-error name="name_en" />
                    </div>

                    <div class="mb-4">
                        <label for="name_hi" class="form-label">{{ __('admin.locations.name_hi') }}</label>
                        <input id="name_hi" name="name_hi" type="text" maxlength="150" lang="hi" value="{{ old('name_hi', $location?->name_hi) }}"
                               @class(['form-control', 'is-invalid' => $errors->has('name_hi')])>
                        <x-field-error name="name_hi" />
                    </div>
                @endif

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">{{ __('admin.common.save') }}</button>
                    <a href="{{ route('admin.locations.index', $backParams) }}" class="btn btn-outline-secondary">{{ __('admin.common.cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
</x-layouts.admin>
