{{-- Excel import: upload → check (nothing saved) → confirm. --}}
<x-layouts.admin :title="__('members.import.title')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ __('members.import.title') }}</h1>
            <p class="text-secondary small mb-0">{{ __('members.import.intro') }}</p>
        </div>
        <a href="{{ route('admin.members.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('admin.common.back') }}</a>
    </div>

    <div class="alert alert-warning small">{{ __('members.import.effect') }}</div>

    @if ($preview !== null)
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">{{ $upload->original_name }}</div>
            <div class="card-body">
                <p class="mb-2">{{ __('members.import.rows', ['count' => $preview->total]) }}</p>
                @if ($preview->isClean())
                    <p class="text-success">{{ __('members.import.clean') }}</p>
                @else
                    <p class="text-danger">{{ __('members.import.problems', ['count' => $preview->errorCount]) }}</p>
                    <ul class="small">
                        @foreach ($preview->errors as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                @endif
                <div class="d-flex flex-wrap gap-2">
                    @if ($preview->isClean())
                        <form method="POST" action="{{ route('admin.members.import.confirm', $upload->uuid) }}" data-confirm="{{ __('members.import.confirm_question') }}">
                            @csrf
                            <button type="submit" class="btn btn-primary">{{ __('members.import.confirm', ['count' => $preview->total]) }}</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('admin.members.import.discard', $upload->uuid) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-secondary">{{ __('members.import.discard') }}</button>
                    </form>
                </div>
            </div>
        </div>
    @else
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-body">
                        <form method="POST" action="{{ route('admin.members.import.store') }}" enctype="multipart/form-data" novalidate>
                            @csrf
                            <label for="file" class="form-label">{{ __('members.import.file') }}</label>
                            <input id="file" name="file" type="file" accept=".xlsx" required @class(['form-control', 'is-invalid' => $errors->has('file')])>
                            <x-field-error name="file" />
                            <button type="submit" class="btn btn-primary mt-3">{{ __('members.import.check') }}</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-body small">
                        <h2 class="h6">{{ __('members.import.columns') }}</h2>
                        <p>
                            @foreach ($columns as $column)
                                <code>{{ $column }}</code>{{ $loop->last ? '' : ', ' }}
                            @endforeach
                        </p>
                        <a href="{{ route('admin.members.import.template') }}" class="btn btn-outline-secondary btn-sm">{{ __('members.import.template') }}</a>
                    </div>
                </div>
            </div>
        </div>

        @if ($log->isNotEmpty())
            <div class="card shadow-sm mt-3">
                <div class="card-header bg-white fw-semibold">{{ __('members.import.log') }}</div>
                <ul class="list-group list-group-flush small">
                    @foreach ($log as $entry)
                        <li class="list-group-item">
                            {{ \App\Support\DateTimeDisplay::format($entry->created_at) }} · {{ $entry->new_value['file'] ?? '' }} ·
                            {{ $entry->action === 'members.imported'
                                ? __('members.import.log_done', ['count' => $entry->new_value['imported'] ?? 0])
                                : __('members.import.log_refused', ['count' => $entry->new_value['errors'] ?? 0]) }}
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endif
</x-layouts.admin>
