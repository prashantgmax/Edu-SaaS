<x-layouts.member :title="__('membership.application.steps.documents')">
    <h1 class="h4 mb-3">{{ __('membership.application.title') }}</h1>
    @include('member.application._steps', ['current' => 'documents'])

    <div class="row g-3">
        @foreach ($documents as $type => $document)
            @php($limit = $limits[$type] ?? [])
            <div class="col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-white fw-semibold">{{ __('membership.fields.'.$type) }}</div>
                    <div class="card-body">
                        <p class="small text-secondary">
                            @if ($type === \App\Models\MemberDocument::TYPE_PROFILE_PHOTO)
                                {{ __('membership.upload.photo_help', ['kb' => $limit['max_kb'] ?? 0, 'min' => $limit['min_width'] ?? 0]) }}
                            @else
                                {{ __('membership.upload.identity_help', ['kb' => $limit['max_kb'] ?? 0]) }}
                            @endif
                        </p>
                        @if ($type === \App\Models\MemberDocument::TYPE_IDENTITY_PROOF)
                            <div class="alert alert-info small">{{ __('membership.upload.identity_advice') }}</div>
                        @endif

                        <p class="small mb-2">
                            <span class="fw-semibold">{{ __('membership.upload.current') }}:</span>
                            @if ($document)
                                {{ $document->fileUpload->original_name }}
                                <a href="{{ route('member.application.documents.file', $document) }}" target="_blank" rel="noopener">
                                    {{ str_starts_with($document->fileUpload->mime_type, 'image/') ? __('membership.upload.view') : __('membership.upload.download') }}
                                </a>
                            @else
                                <span class="text-secondary">{{ __('membership.upload.none') }}</span>
                            @endif
                        </p>

                        <form method="POST" action="{{ route('member.application.documents.store', $type) }}" enctype="multipart/form-data" novalidate>
                            @csrf
                            <label for="document-{{ $type }}" class="form-label small">{{ __('membership.upload.choose_file') }}</label>
                            <input id="document-{{ $type }}" name="document" type="file" required
                                   accept="{{ implode(',', $limit['mime_types'] ?? []) }}"
                                   @class(['form-control', 'is-invalid' => $errors->has('document_'.$type) || ($errors->has('document') && old('type') === $type)])>
                            @error('document_'.$type)
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                            <input type="hidden" name="type" value="{{ $type }}">
                            <button type="submit" class="btn btn-outline-primary btn-sm mt-2">
                                {{ $document ? __('membership.upload.replace') : __('membership.upload.upload') }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    @if ($errors->has('document'))
        <div class="alert alert-danger mt-3" role="alert">{{ $errors->first('document') }}</div>
    @endif

    <div class="d-flex flex-wrap gap-2 mt-4">
        <a href="{{ route('member.application.personal') }}" class="btn btn-outline-secondary">{{ __('membership.application.back') }}</a>
        <a href="{{ route('member.application.plan') }}" class="btn btn-primary">{{ __('membership.application.steps.plan') }}</a>
    </div>
</x-layouts.member>
