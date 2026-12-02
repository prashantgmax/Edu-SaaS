<x-layouts.admin :title="__('members.export.title')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ __('members.export.title') }}</h1>
            <p class="text-secondary small mb-0">{{ __('members.export.intro') }}</p>
        </div>
        <a href="{{ route('admin.members.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('admin.common.back') }}</a>
    </div>

    <div class="card shadow-sm">
        <ul class="list-group list-group-flush">
            @forelse ($files as $file)
                <li class="list-group-item d-flex flex-wrap justify-content-between gap-2">
                    <a href="{{ route('admin.members.exports.download', $file->uuid) }}">{{ $file->original_name }}</a>
                    <span class="small text-secondary">{{ \App\Support\DateTimeDisplay::format($file->created_at) }}</span>
                </li>
            @empty
                <li class="list-group-item text-secondary">{{ __('members.export.none') }}</li>
            @endforelse
        </ul>
    </div>
</x-layouts.admin>
