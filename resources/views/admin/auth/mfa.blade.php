<x-layouts.admin-guest :title="__('auth.admin.mfa_title')">
    <div class="card shadow-sm">
        <div class="card-body p-4">
            <h1 class="h4 mb-2">{{ __('auth.admin.mfa_heading') }}</h1>
            <p class="text-secondary small">
                {{ $destination ? __('auth.admin.mfa_intro', ['destination' => $destination]) : __('auth.admin.mfa_intro_generic') }}
            </p>

            <form method="POST" action="{{ route('admin.mfa.verify') }}" novalidate>
                @csrf
                <x-otp-field />
                <button type="submit" class="btn btn-dark w-100">{{ __('auth.admin.mfa_submit') }}</button>
            </form>

            <div class="d-flex justify-content-between mt-3">
                <a href="{{ route('admin.login') }}" class="btn btn-link btn-sm px-0">{{ __('auth.admin.cancel') }}</a>
                <form method="POST" action="{{ route('admin.mfa.resend') }}">
                    @csrf
                    <button type="submit" class="btn btn-link btn-sm px-0">{{ __('auth.otp.resend') }}</button>
                </form>
            </div>
        </div>
    </div>
</x-layouts.admin-guest>
