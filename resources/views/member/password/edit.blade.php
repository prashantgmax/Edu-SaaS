{{-- Password Management (SRS §6). --}}
<x-layouts.member :title="__('member.menu.password')">
    <h1 class="h4 mb-1">{{ __('member.menu.password') }}</h1>
    <p class="text-secondary">{{ __('member.password.intro') }}</p>

    <form method="POST" action="{{ route('member.password.update') }}" novalidate style="max-width: 30rem;">
        @csrf
        @method('PUT')
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="mb-3">
                    <label for="current_password" class="form-label">{{ __('member.password.current') }}</label>
                    <input id="current_password" name="current_password" type="password" maxlength="255" required autocomplete="current-password" @class(['form-control', 'is-invalid' => $errors->has('current_password')])>
                    <x-field-error name="current_password" />
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">{{ __('auth.passwords.new_password') }}</label>
                    <input id="password" name="password" type="password" maxlength="128" required autocomplete="new-password" aria-describedby="password-help" @class(['form-control', 'is-invalid' => $errors->has('password')])>
                    <div id="password-help" class="form-text">{{ __('auth.register.password_help') }}</div>
                    <x-field-error name="password" />
                </div>
                <div class="mb-0">
                    <label for="password_confirmation" class="form-label">{{ __('auth.passwords.new_password_confirmation') }}</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" maxlength="128" required autocomplete="new-password" class="form-control">
                </div>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">{{ __('member.password.submit') }}</button>
    </form>
</x-layouts.member>
