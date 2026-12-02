<x-layouts.admin :title="__('admin.plans.title')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ __('admin.plans.title') }}</h1>
            <p class="text-secondary small mb-0">{{ __('admin.plans.intro') }}</p>
        </div>
        <a href="{{ route('admin.plans.create') }}" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>{{ __('admin.plans.create') }}
        </a>
    </div>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('admin.plans.name') }}</th>
                        <th scope="col">{{ __('admin.plans.code') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.plans.registration_fee') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.plans.renewal_fee') }}</th>
                        <th scope="col">{{ __('admin.plans.validity_months') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.plans.members') }}</th>
                        <th scope="col">{{ __('admin.users.status') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($plans as $plan)
                        <tr>
                            <td>
                                {{ $plan->localized('name') }}
                                @if ($plan->localized('description'))
                                    <div class="small text-secondary">{{ \Illuminate\Support\Str::limit($plan->localized('description'), 120) }}</div>
                                @endif
                            </td>
                            <td class="font-monospace small">{{ $plan->code }}</td>
                            @foreach ([\App\Models\MembershipPlan::PURPOSE_REGISTRATION, \App\Models\MembershipPlan::PURPOSE_RENEWAL] as $purpose)
                                <td class="text-end">
                                    {{ \App\Support\Money::format($plan->feeFor($purpose), $plan->currency) }}
                                    @unless ($plan->requiresPayment($purpose))
                                        <div class="small text-secondary">{{ __('admin.plans.no_fee') }}</div>
                                    @endunless
                                </td>
                            @endforeach
                            <td class="small">
                                {{ $plan->validity_months === null ? __('admin.plans.validity_none') : __('admin.plans.validity_value', ['count' => $plan->validity_months]) }}
                            </td>
                            <td class="text-end">{{ $plan->members_count }}</td>
                            <td>
                                <span @class(['badge', 'text-bg-success' => $plan->is_active, 'text-bg-secondary' => ! $plan->is_active])>
                                    {{ __($plan->is_active ? 'admin.status.active' : 'admin.status.inactive') }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                    <a href="{{ route('admin.plans.edit', $plan) }}" class="btn btn-outline-secondary btn-sm">{{ __('admin.common.edit') }}</a>
                                    <form method="POST" action="{{ route('admin.plans.status', $plan) }}">
                                        @csrf
                                        <input type="hidden" name="active" value="{{ $plan->is_active ? 0 : 1 }}">
                                        <button type="submit" @class(['btn btn-sm', 'btn-outline-warning' => $plan->is_active, 'btn-outline-success' => ! $plan->is_active])>
                                            {{ __($plan->is_active ? 'admin.common.deactivate' : 'admin.common.activate') }}
                                        </button>
                                    </form>
                                    @if ($plan->members_count === 0)
                                        <form method="POST" action="{{ route('admin.plans.destroy', $plan) }}" data-confirm="{{ __('admin.common.confirm_delete') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('admin.common.delete') }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-secondary py-4">{{ __('admin.plans.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <p class="small text-secondary mt-2">{{ __('admin.plans.tax_note') }}</p>
</x-layouts.admin>
