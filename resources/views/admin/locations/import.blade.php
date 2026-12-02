<x-layouts.admin :title="__('admin.locations.import.title')">
    <h1 class="h4 mb-1">{{ __('admin.locations.import.title') }}</h1>
    <p class="text-secondary small">{{ __('admin.locations.import.intro') }}</p>

    @if (session('import_errors'))
        <div class="card border-danger shadow-sm mb-3">
            <div class="card-header bg-danger-subtle fw-semibold">{{ __('admin.locations.import.errors_title') }}</div>
            <ul class="list-group list-group-flush small">
                @foreach (session('import_errors') as $message)
                    <li class="list-group-item">{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (session('import_result'))
        @php($result = session('import_result'))
        <div class="card border-success shadow-sm mb-3">
            <div class="card-header bg-success-subtle fw-semibold">{{ __('admin.locations.import.result_title') }}</div>
            <div class="card-body">
                <p class="small mb-2">
                    {{ __('admin.locations.import.rows', ['count' => $result['rows']]) }} ·
                    {{ __('admin.locations.import.hindi_filled', ['count' => $result['hindi_filled']]) }}
                </p>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('admin.locations.level') }}</th>
                                <th scope="col" class="text-end">{{ __('admin.locations.import.created') }}</th>
                                <th scope="col" class="text-end">{{ __('admin.locations.import.restored') }}</th>
                                <th scope="col" class="text-end">{{ __('admin.locations.import.existing') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (array_keys($result['created']) as $level)
                                <tr>
                                    <td>{{ __('admin.locations.levels.'.$level) }}</td>
                                    <td class="text-end">{{ $result['created'][$level] }}</td>
                                    <td class="text-end">{{ $result['restored'][$level] }}</td>
                                    <td class="text-end">{{ $result['existing'][$level] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.locations.import.store') }}" enctype="multipart/form-data" novalidate>
                        @csrf
                        <div class="mb-3">
                            <label for="file" class="form-label">{{ __('admin.locations.import.file') }}</label>
                            <input id="file" name="file" type="file" accept=".csv,text/csv" required
                                   @class(['form-control', 'is-invalid' => $errors->has('file')])>
                            <x-field-error name="file" />
                        </div>
                        <div class="form-check mb-3">
                            <input id="dry_run" name="dry_run" type="checkbox" value="1" class="form-check-input" @checked(old('dry_run'))>
                            <label for="dry_run" class="form-check-label">{{ __('admin.locations.import.dry_run') }}</label>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary">{{ __('admin.locations.import.submit') }}</button>
                            <a href="{{ route('admin.locations.index') }}" class="btn btn-outline-secondary">{{ __('admin.common.back') }}</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-body small">
                    <h2 class="h6">{{ __('admin.locations.import.columns') }}</h2>
                    <ul class="mb-3">
                        @foreach ($columns as $column)
                            <li>
                                <code>{{ $column }}</code>
                                — {{ __(in_array($column, $required, true) ? 'admin.locations.import.required' : 'admin.locations.import.optional') }}
                            </li>
                        @endforeach
                    </ul>
                    <p>{{ __('admin.locations.import.rules') }}</p>
                    <p>{{ __('admin.locations.import.limits', ['rows' => $maxRows, 'kb' => $maxKb]) }}</p>
                    <p class="text-secondary">{{ __('admin.locations.import.source_note') }}</p>
                    <a href="{{ route('admin.locations.import.template') }}" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-download me-1" aria-hidden="true"></i>{{ __('admin.locations.import.template') }}
                    </a>
                </div>
            </div>
        </div>
    </div>
</x-layouts.admin>
