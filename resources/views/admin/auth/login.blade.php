<x-layouts.admin-guest :title="__('auth.admin.login_title')">
    <div class="card shadow-sm">
        <div class="card-body p-4">
            <h1 class="h4 mb-2">{{ __('auth.admin.login_heading') }}</h1>
            <p class="text-secondary small">{{ __('auth.admin.login_intro') }}</p>

            <form method="POST" action="{{ route('admin.login.store') }}" novalidate>
                @csrf
                <div class="mb-3">
                    <label for="identifier" class="form-label">{{ __('auth.login.identifier') }}</label>
                    <input id="identifier" name="identifier" type="text" value="{{ old('identifier') }}" maxlength="255" required autofocus autocomplete="username"
                           @class(['form-control', 'is-invalid' => $errors->has('identifier')])>
                    <x-field-error name="identifier" />
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">{{ __('auth.login.password') }}</label>
                    <input id="password" name="password" type="password" maxlength="255" required autocomplete="current-password"
                           @class(['form-control', 'is-invalid' => $errors->has('password')])>
                    <x-field-error name="password" />
                </div>
                <div class="text-end mb-3">
                    {{-- New administrators set their first password here (no password is ever shared). --}}
                    <a href="{{ route('password.request') }}" class="small">{{ __('auth.login.forgot') }}</a>
                </div>
                <button type="submit" class="btn btn-dark w-100">{{ __('auth.login.submit') }}</button>
            </form>
        </div>
    </div>
</x-layouts.admin-guest>
