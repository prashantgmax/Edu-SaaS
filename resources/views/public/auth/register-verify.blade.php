<x-layouts.public :title="__('auth.register.verify_title')" :noindex="true">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-2">{{ __('auth.register.verify_heading') }}</h1>
                    <p class="text-secondary small">{{ __('auth.register.verify_intro', ['destination' => $destination]) }}</p>

                    <form method="POST" action="{{ route('register.verify.store') }}" novalidate>
                        @csrf
                        <x-otp-field />
                        <button type="submit" class="btn btn-primary w-100">{{ __('auth.register.verify_submit') }}</button>
                    </form>

                    <form method="POST" action="{{ route('register.resend') }}" class="text-center mt-3">
                        @csrf
                        <button type="submit" class="btn btn-link btn-sm">{{ __('auth.otp.resend') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-layouts.public>
