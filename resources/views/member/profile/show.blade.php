{{-- My Profile (SRS §6): the member's own SRS §4.1 details. --}}
<x-layouts.member :title="__('member.menu.profile')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <h1 class="h4 mb-0">{{ __('member.menu.profile') }}</h1>
        @if ($member !== null && ! $member->isDraft())
            <a href="{{ route('member.profile.edit') }}" class="btn btn-outline-primary btn-sm">{{ __('member.menu.edit_profile') }}</a>
        @endif
    </div>

    @if ($member === null)
        <p class="text-secondary">{{ __('member.profile.not_started') }}</p>
        <a href="{{ route('member.application.show') }}" class="btn btn-primary">{{ __('membership.application.start') }}</a>
    @else
        @if ($member->isDraft())
            <div class="alert alert-info">
                {{ __('member.profile.draft') }}
                <a href="{{ route('member.application.personal') }}" class="alert-link">{{ __('membership.application.continue') }}</a>
            </div>
        @endif

        <div class="row g-3">
            <div class="col-lg-8">
                <div class="card shadow-sm">
                    <div class="card-body">
                        <dl class="row mb-0">
                            @include('admin.members._profile')
                        </dl>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card shadow-sm">
                    <div class="card-header bg-white fw-semibold">{{ __('member.profile.documents') }}</div>
                    <div class="card-body">
                        @if ($photo)
                            <img src="{{ route('member.application.documents.file', $photo) }}" alt="{{ __('membership.fields.profile_photo') }}" class="border rounded mb-3" style="width: 8rem; height: 10rem; object-fit: cover;">
                        @else
                            <p class="mb-2">{{ __('membership.fields.profile_photo') }}: <span class="text-secondary">{{ __('member.profile.no_document') }}</span></p>
                        @endif
                        <p class="mb-0">
                            {{ __('membership.fields.identity_proof') }}:
                            @if ($identity)
                                <a href="{{ route('member.application.documents.file', $identity) }}" target="_blank" rel="noopener">{{ $identity->fileUpload->original_name }}</a>
                            @else
                                <span class="text-secondary">{{ __('member.profile.no_document') }}</span>
                            @endif
                        </p>
                    </div>
                </div>
            </div>
        </div>
    @endif
</x-layouts.member>
