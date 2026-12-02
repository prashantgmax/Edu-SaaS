{{-- Support Tickets (SRS §6, §17). Creating and replying: Phase 22. --}}
<x-layouts.member :title="__('member.menu.support')">
    <h1 class="h4 mb-3">{{ __('member.menu.support') }}</h1>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">{{ __('member.support.number') }}</th>
                        <th scope="col">{{ __('member.support.subject') }}</th>
                        <th scope="col">{{ __('member.support.category') }}</th>
                        <th scope="col">{{ __('member.support.status') }}</th>
                        <th scope="col">{{ __('member.support.created') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tickets as $ticket)
                        <tr>
                            <td class="font-monospace small">{{ $ticket->ticket_number }}</td>
                            <td>{{ $ticket->subject }}</td>
                            <td>{{ $ticket->category?->localized('name') }}</td>
                            <td><span class="badge text-bg-light border">{{ $ticket->status->label() }}</span></td>
                            <td class="small">{{ \App\Support\DateTimeDisplay::format($ticket->created_at) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">{{ __('member.support.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $tickets->links() }}</div>
</x-layouts.member>
