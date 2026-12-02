<x-layouts.public :title="__('auth.login.title')">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">{{ __('auth.login.heading') }}</h1>

                    <form method="POST" action="{{ route('login.store') }}" novalidate>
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

                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div class="form-check">
                                <input id="remember" name="remember" type="checkbox" value="1" class="form-check-input" @checked(old('remember'))>
                                <label for="remember" class="form-check-label">{{ __('auth.login.remember') }}</label>
                            </div>
                            <a href="{{ route('password.request') }}" class="small">{{ __('auth.login.forgot') }}</a>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">{{ __('auth.login.submit') }}</button>
                    </form>

                    <p class="text-center small mt-3 mb-0">
                        {{ __('auth.login.no_account') }} <a href="{{ route('register') }}">{{ __('auth.login.create_account') }}</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</x-layouts.public>
