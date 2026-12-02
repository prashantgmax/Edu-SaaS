<x-layouts.public :title="__('public.home.title')">
    <section class="py-4 py-lg-5 text-center">
        <h1 class="display-6 fw-semibold">
            {{ __('public.home.heading', ['organization' => \App\Support\Organization::name()]) }}
        </h1>
        <p class="lead text-secondary mx-auto" style="max-width: 48rem;">{{ __('public.home.intro') }}</p>
    </section>

    <div class="row g-4">
        <div class="col-md-6">
            <div class="card h-100 shadow-sm">
                <div class="card-body">
                    <h2 class="h5"><i class="bi bi-person-vcard me-2 text-primary" aria-hidden="true"></i>{{ __('public.home.membership_heading') }}</h2>
                    <p class="mb-0 text-secondary">{{ __('public.home.membership_text') }}</p>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card h-100 shadow-sm">
                <div class="card-body">
                    <h2 class="h5"><i class="bi bi-check2-square me-2 text-primary" aria-hidden="true"></i>{{ __('public.home.elections_heading') }}</h2>
                    <p class="mb-0 text-secondary">{{ __('public.home.elections_text') }}</p>
                </div>
            </div>
        </div>
    </div>

    <p class="small text-secondary text-center mt-4 mb-0">{{ __('public.home.content_notice') }}</p>
</x-layouts.public>
