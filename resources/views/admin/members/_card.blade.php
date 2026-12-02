{{-- Membership card panel (Phase 9): needs $member and $card. --}}
@if ($member->status === \App\Enums\MembershipStatus::Approved && (auth('admin')->user()->can('cards.generate') || auth('admin')->user()->can('cards.revoke')))
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold">{{ __('cards.admin.title') }}</div>
        <div class="card-body small">
            <p>{{ $card ? __('cards.admin.generated', ['date' => \App\Support\DateTimeDisplay::format($card->generated_at)]) : __('cards.admin.none') }}</p>
            @can('cards.generate')
                <form method="POST" action="{{ route('admin.members.card.regenerate', $member) }}" data-confirm="{{ __('cards.admin.regenerate_confirm') }}" class="mb-3">
                    @csrf
                    <button type="submit" class="btn btn-outline-primary btn-sm">{{ __('cards.admin.regenerate') }}</button>
                </form>
            @endcan
            @if ($card)
                @can('cards.revoke')
                    <form method="POST" action="{{ route('admin.members.card.revoke', $member) }}" data-confirm="{{ __('cards.admin.revoke_confirm') }}">
                        @csrf
                        <label for="revoke_reason" class="form-label">{{ __('cards.admin.reason') }}</label>
                        <input id="revoke_reason" name="revoke_reason" type="text" maxlength="1000" @class(['form-control form-control-sm', 'is-invalid' => $errors->has('revoke_reason')])>
                        <x-field-error name="revoke_reason" />
                        <button type="submit" class="btn btn-outline-danger btn-sm mt-2">{{ __('cards.admin.revoke') }}</button>
                    </form>
                @endcan
            @endif
        </div>
    </div>
@endif
