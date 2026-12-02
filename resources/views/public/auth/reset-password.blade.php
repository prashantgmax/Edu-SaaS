<x-layouts.public :title="__('auth.passwords.reset_title')" :noindex="true">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-2">{{ __('auth.passwords.reset_heading') }}</h1>
                    <p class="text-secondary small">{{ __('auth.passwords.reset_intro') }}</p>

                    <form method="POST" action="{{ route('password.update') }}" novalidate>
                        @csrf
                        <x-otp-field />

                        <div class="mb-3">
                            <label for="password" class="form-label">{{ __('auth.passwords.new_password') }}</label>
                            <input id="password" name="password" type="password" maxlength="128" required autocomplete="new-password"
                                   @class(['form-control', 'is-invalid' => $errors->has('password')]) aria-describedby="password-help">
                            <div id="password-help" class="form-text">{{ __('auth.register.password_help') }}</div>
                            <x-field-error name="password" />
                        </div>

                        <div class="mb-3">
                            <label for="password_confirmation" class="form-label">{{ __('auth.passwords.new_password_confirmation') }}</label>
                            <input id="password_confirmation" name="password_confirmation" type="password" maxlength="128" required autocomplete="new-password" class="form-control">
                        </div>

                        <button type="submit" class="btn btn-primary w-100">{{ __('auth.passwords.reset_submit') }}</button>
                    </form>

                    <form method="POST" action="{{ route('password.resend') }}" class="text-center mt-3">
                        @csrf
                        <button type="submit" class="btn btn-link btn-sm">{{ __('auth.otp.resend') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-layouts.public>
