@php($editing = $plan !== null)
@php($currency = $plan?->currency ?? config('eams.currency', 'INR'))

<x-layouts.admin :title="$editing ? __('admin.plans.edit_title') : __('admin.plans.create')">
    <h1 class="h4 mb-3">{{ $editing ? __('admin.plans.edit_title') : __('admin.plans.create') }}</h1>

    <div class="card shadow-sm" style="max-width: 48rem;">
        <div class="card-body">
            <form method="POST" action="{{ $editing ? route('admin.plans.update', $plan) : route('admin.plans.store') }}" novalidate>
                @csrf
                @if ($editing)
                    @method('PUT')
                @endif

                <div class="mb-3">
                    <label for="code" class="form-label">{{ __('admin.plans.code') }}</label>
                    @if ($editing)
                        <input id="code" type="text" class="form-control font-monospace" value="{{ $plan->code }}" disabled aria-describedby="code-help">
                        <div id="code-help" class="form-text">{{ __('admin.plans.code_fixed') }}</div>
                    @else
                        <input id="code" name="code" type="text" maxlength="40" required value="{{ old('code') }}" aria-describedby="code-help"
                               @class(['form-control font-monospace', 'is-invalid' => $errors->has('code')]) style="max-width: 20rem;">
                        <div id="code-help" class="form-text">{{ __('admin.plans.code_help') }}</div>
                        <x-field-error name="code" />
                    @endif
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="name_en" class="form-label">{{ __('admin.plans.name_en') }}</label>
                        <input id="name_en" name="name_en" type="text" maxlength="150" required value="{{ old('name_en', $plan?->name_en) }}"
                               @class(['form-control', 'is-invalid' => $errors->has('name_en')])>
                        <x-field-error name="name_en" />
                    </div>
                    <div class="col-md-6">
                        <label for="name_hi" class="form-label">{{ __('admin.plans.name_hi') }}</label>
                        <input id="name_hi" name="name_hi" type="text" maxlength="150" required lang="hi" value="{{ old('name_hi', $plan?->name_hi) }}"
                               @class(['form-control', 'is-invalid' => $errors->has('name_hi')])>
                        <x-field-error name="name_hi" />
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="description_en" class="form-label">{{ __('admin.plans.description_en') }}</label>
                        <textarea id="description_en" name="description_en" rows="3" maxlength="2000"
                                  @class(['form-control', 'is-invalid' => $errors->has('description_en')])>{{ old('description_en', $plan?->description_en) }}</textarea>
                        <x-field-error name="description_en" />
                    </div>
                    <div class="col-md-6">
                        <label for="description_hi" class="form-label">{{ __('admin.plans.description_hi') }}</label>
                        <textarea id="description_hi" name="description_hi" rows="3" maxlength="2000" lang="hi"
                                  @class(['form-control', 'is-invalid' => $errors->has('description_hi')])>{{ old('description_hi', $plan?->description_hi) }}</textarea>
                        <x-field-error name="description_hi" />
                    </div>
                </div>

                <div class="row g-3 mb-1">
                    @foreach (['registration_fee', 'renewal_fee'] as $fee)
                        <div class="col-md-6">
                            <label for="{{ $fee }}" class="form-label">{{ __('admin.plans.'.$fee) }} ({{ $currency }})</label>
                            <input id="{{ $fee }}" name="{{ $fee }}" type="text" inputmode="decimal" maxlength="13" required aria-describedby="fee-help"
                                   value="{{ old($fee, $plan?->{$fee}) }}" @class(['form-control', 'is-invalid' => $errors->has($fee)])>
                            <x-field-error :name="$fee" />
                        </div>
                    @endforeach
                </div>
                <div id="fee-help" class="form-text mb-3">{{ __('admin.plans.fee_help', ['currency' => $currency]) }} {{ __('admin.plans.tax_note') }}</div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="validity_months" class="form-label">{{ __('admin.plans.validity_months') }}</label>
                        <input id="validity_months" name="validity_months" type="number" min="1" max="1200" step="1" aria-describedby="validity-help"
                               value="{{ old('validity_months', $plan?->validity_months) }}" @class(['form-control', 'is-invalid' => $errors->has('validity_months')])>
                        <div id="validity-help" class="form-text">{{ __('admin.plans.validity_help') }}</div>
                        <x-field-error name="validity_months" />
                    </div>
                    <div class="col-md-6">
                        <label for="sort_order" class="form-label">{{ __('admin.common.sort_order') }}</label>
                        <input id="sort_order" name="sort_order" type="number" min="0" max="65535" step="1"
                               value="{{ old('sort_order', $plan?->sort_order ?? 0) }}" @class(['form-control', 'is-invalid' => $errors->has('sort_order')])>
                        <x-field-error name="sort_order" />
                    </div>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">{{ __('admin.common.save') }}</button>
                    <a href="{{ route('admin.plans.index') }}" class="btn btn-outline-secondary">{{ __('admin.common.cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
</x-layouts.admin>
