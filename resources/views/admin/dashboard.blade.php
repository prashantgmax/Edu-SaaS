<x-layouts.admin :title="__('auth.admin_dashboard.title')">
    <h1 class="h4 mb-1">{{ __('auth.admin_dashboard.welcome', ['name' => $user->name]) }}</h1>
    <p class="text-secondary">{{ __('auth.admin_dashboard.role', ['role' => $user->role?->label()]) }}</p>

    <div class="card shadow-sm">
        <div class="card-body">
            <p class="mb-0 text-secondary">{{ __('auth.admin_dashboard.coming_soon') }}</p>
        </div>
    </div>
</x-layouts.admin>
