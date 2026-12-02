{{-- Website notifications (SRS §6, §13): a fixed label per event, never the stored data. --}}
<x-layouts.member :title="__('member.menu.notifications')">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <h1 class="h4 mb-0">{{ __('member.menu.notifications') }}</h1>
        @if ($notifications->contains(fn ($notification) => $notification->read_at === null))
            <form method="POST" action="{{ route('member.notifications.read-all') }}">
                @csrf
                <button type="submit" class="btn btn-outline-secondary btn-sm">{{ __('member.notifications.mark_all') }}</button>
            </form>
        @endif
    </div>

    <div class="card shadow-sm">
        <ul class="list-group list-group-flush">
            @forelse ($notifications as $notification)
                @php($label = 'member.notifications.events.'.preg_replace('/[^a-z_]/', '', is_string($notification->data['event'] ?? null) ? $notification->data['event'] : ''))
                <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        {{ is_string(__($label)) && __($label) !== $label ? __($label) : __('member.notifications.events.other') }}
                        @if ($notification->read_at === null)
                            <span class="badge text-bg-primary">{{ __('member.notifications.new') }}</span>
                        @endif
                        <div class="small text-secondary">{{ \App\Support\DateTimeDisplay::format($notification->created_at) }}</div>
                    </div>
                    @if ($notification->read_at === null)
                        <form method="POST" action="{{ route('member.notifications.read', $notification->id) }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-secondary btn-sm">{{ __('member.notifications.mark_read') }}</button>
                        </form>
                    @endif
                </li>
            @empty
                <li class="list-group-item text-secondary">{{ __('member.notifications.empty') }}</li>
            @endforelse
        </ul>
    </div>

    <div class="mt-3">{{ $notifications->links() }}</div>
</x-layouts.member>
