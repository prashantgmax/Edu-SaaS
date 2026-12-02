<x-layouts.admin :title="__('admin.masters.title')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ __('admin.masters.title') }}</h1>
            <p class="text-secondary small mb-0">{{ __('admin.masters.intro') }}</p>
        </div>
        <a href="{{ route('admin.masters.create', $type) }}" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>{{ __('admin.masters.create') }}
        </a>
    </div>

    @if ($placeholders > 0)
        <div class="alert alert-warning small">{{ __('admin.masters.placeholder_notice', ['count' => $placeholders]) }}</div>
    @endif

    <ul class="nav nav-tabs mb-3">
        @foreach ($types as $listType)
            <li class="nav-item">
                <a @class(['nav-link', 'active' => $listType === $type]) href="{{ route('admin.masters.index', ['type' => $listType]) }}"
                   @if ($listType === $type) aria-current="page" @endif>{{ __('admin.masters.types.'.$listType) }}</a>
            </li>
        @endforeach
    </ul>

    @if ($type === \App\Models\MasterOption::TYPE_DESIGNATION)
        <p class="small text-secondary">{{ __('admin.masters.designation_other_note') }}</p>
    @endif

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('admin.masters.name_en') }}</th>
                        <th scope="col">{{ __('admin.masters.name_hi') }}</th>
                        <th scope="col">{{ __('admin.masters.code') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.common.sort_order') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.masters.uses') }}</th>
                        <th scope="col">{{ __('admin.users.status') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($options as $option)
                        @php($uses = (int) ($usage[$option->id] ?? 0))
                        <tr>
                            <td>
                                {{ $option->name_en }}
                                @if ($option->is_placeholder)
                                    <span class="badge text-bg-warning">{{ __('admin.masters.placeholder') }}</span>
                                @endif
                            </td>
                            <td lang="hi">{{ $option->name_hi }}</td>
                            <td class="font-monospace small">{{ $option->code }}</td>
                            <td class="text-end">{{ $option->sort_order }}</td>
                            <td class="text-end">{{ $uses }}</td>
                            <td>
                                <span @class(['badge', 'text-bg-success' => $option->is_active, 'text-bg-secondary' => ! $option->is_active])>
                                    {{ __($option->is_active ? 'admin.status.active' : 'admin.status.inactive') }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                    <a href="{{ route('admin.masters.edit', $option) }}" class="btn btn-outline-secondary btn-sm">{{ __('admin.common.edit') }}</a>
                                    <form method="POST" action="{{ route('admin.masters.status', $option) }}">
                                        @csrf
                                        <input type="hidden" name="active" value="{{ $option->is_active ? 0 : 1 }}">
                                        <button type="submit" @class(['btn btn-sm', 'btn-outline-warning' => $option->is_active, 'btn-outline-success' => ! $option->is_active])>
                                            {{ __($option->is_active ? 'admin.common.deactivate' : 'admin.common.activate') }}
                                        </button>
                                    </form>
                                    @if ($uses === 0)
                                        <form method="POST" action="{{ route('admin.masters.destroy', $option) }}" data-confirm="{{ __('admin.common.confirm_delete') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('admin.common.delete') }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-secondary py-4">{{ __('admin.masters.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.admin>
