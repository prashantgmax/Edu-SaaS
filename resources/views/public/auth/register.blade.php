<x-layouts.public :title="__('auth.register.title')">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-2">{{ __('auth.register.heading') }}</h1>
                    <p class="text-secondary small">{{ __('auth.register.intro') }}</p>

                    <form method="POST" action="{{ route('register.store') }}" novalidate>
                        @csrf

                        <div class="mb-3">
                            <label for="name" class="form-label">{{ __('auth.register.name') }}</label>
                            <input id="name" name="name" type="text" value="{{ old('name') }}" maxlength="150" required autocomplete="name"
                                   @class(['form-control', 'is-invalid' => $errors->has('name')])>
                            <x-field-error name="name" />
                        </div>

                        <div class="mb-3">
                            <label for="mobile" class="form-label">{{ __('auth.register.mobile') }}</label>
                            <input id="mobile" name="mobile" type="tel" value="{{ old('mobile') }}" maxlength="20" required autocomplete="tel" inputmode="tel"
                                   @class(['form-control', 'is-invalid' => $errors->has('mobile')]) aria-describedby="mobile-help">
                            <div id="mobile-help" class="form-text">{{ __('auth.register.mobile_help') }}</div>
                            <x-field-error name="mobile" />
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">{{ __('auth.register.email') }}</label>
                            <input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="255" required autocomplete="email"
                                   @class(['form-control', 'is-invalid' => $errors->has('email')])>
                            <x-field-error name="email" />
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-sm-6">
                                <label for="password" class="form-label">{{ __('auth.register.password') }}</label>
                                <input id="password" name="password" type="password" maxlength="128" required autocomplete="new-password"
                                       @class(['form-control', 'is-invalid' => $errors->has('password')]) aria-describedby="password-help">
                            </div>
                            <div class="col-sm-6">
                                <label for="password_confirmation" class="form-label">{{ __('auth.register.password_confirmation') }}</label>
                                <input id="password_confirmation" name="password_confirmation" type="password" maxlength="128" required autocomplete="new-password" class="form-control">
                            </div>
                            <div class="col-12 mt-1">
                                <div id="password-help" class="form-text">{{ __('auth.register.password_help') }}</div>
                                <x-field-error name="password" />
                            </div>
                        </div>

                        <div class="form-check mb-2">
                            <input id="accept_terms" name="accept_terms" type="checkbox" value="1" @checked(old('accept_terms'))
                                   @class(['form-check-input', 'is-invalid' => $errors->has('accept_terms')]) required>
                            <label for="accept_terms" class="form-check-label">{{ __('auth.register.accept_terms') }}</label>
                            <x-field-error name="accept_terms" />
                        </div>

                        <div class="form-check mb-4">
                            <input id="whatsapp_opt_in" name="whatsapp_opt_in" type="checkbox" value="1" @checked(old('whatsapp_opt_in')) class="form-check-input" aria-describedby="whatsapp-help">
                            <label for="whatsapp_opt_in" class="form-check-label">{{ __('auth.register.whatsapp_opt_in') }}</label>
                            <div id="whatsapp-help" class="form-text">{{ __('auth.register.whatsapp_opt_in_help') }}</div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">{{ __('auth.register.submit') }}</button>
                    </form>

                    <p class="text-center small mt-3 mb-0">
                        {{ __('auth.register.have_account') }} <a href="{{ route('login') }}">{{ __('auth.login.submit') }}</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</x-layouts.public>
