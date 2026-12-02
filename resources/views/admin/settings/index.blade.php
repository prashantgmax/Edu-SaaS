<x-layouts.admin :title="__('admin.settings.title')">
    <h1 class="h4 mb-1">{{ __('admin.settings.title') }}</h1>
    <p class="text-secondary small">{{ __('admin.settings.intro') }}</p>

    <div class="card shadow-sm" style="max-width: 44rem;">
        <ul class="list-group list-group-flush">
            @foreach ($settings as $key => $value)
                <li class="list-group-item d-flex justify-content-between gap-3">
                    <span class="small">{{ __('admin.settings.'.$key) }}</span>
                    <span class="small font-monospace text-end">{{ $value }}</span>
                </li>
            @endforeach
        </ul>
    </div>

    <h2 class="h6 mt-4 mb-1">{{ __('approvals.settings.title') }}</h2>
    <p class="text-secondary small">{{ __('approvals.settings.intro') }}</p>
    <div class="card shadow-sm" style="max-width: 44rem;">
        <ul class="list-group list-group-flush">
            @foreach ($approvals as $key => $state)
                <li class="list-group-item d-flex justify-content-between gap-3">
                    <span class="small">{{ __('approvals.actions.'.$key) }}</span>
                    <span class="small text-end">{{ __('approvals.settings.'.$state) }}</span>
                </li>
            @endforeach
            <li class="list-group-item d-flex justify-content-between gap-3">
                <span class="small">{{ __('approvals.settings.expires') }}</span>
                <span class="small text-end">{{ is_int($approvalHours) ? __('approvals.settings.expires_hours', ['count' => $approvalHours]) : __('approvals.settings.expires_none') }}</span>
            </li>
        </ul>
    </div>
</x-layouts.admin>
