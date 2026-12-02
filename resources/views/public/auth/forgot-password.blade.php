<x-layouts.public :title="__('auth.passwords.forgot_title')">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-2">{{ __('auth.passwords.forgot_heading') }}</h1>
                    <p class="text-secondary small">{{ __('auth.passwords.forgot_intro') }}</p>

                    <form method="POST" action="{{ route('password.email') }}" novalidate>
                        @csrf
                        <div class="mb-3">
                            <label for="identifier" class="form-label">{{ __('auth.login.identifier') }}</label>
                            <input id="identifier" name="identifier" type="text" value="{{ old('identifier') }}" maxlength="255" required autofocus autocomplete="username"
                                   @class(['form-control', 'is-invalid' => $errors->has('identifier')])>
                            <x-field-error name="identifier" />
                        </div>
                        <button type="submit" class="btn btn-primary w-100">{{ __('auth.passwords.forgot_submit') }}</button>
                    </form>

                    <p class="text-center small mt-3 mb-0"><a href="{{ route('login') }}">{{ __('auth.passwords.back_to_login') }}</a></p>
                </div>
            </div>
        </div>
    </div>
</x-layouts.public>
