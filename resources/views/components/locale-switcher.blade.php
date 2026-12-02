{{-- Language switcher: plain POST form (works without JavaScript). --}}
@props(['class' => ''])

<form method="POST" action="{{ route('locale.switch') }}" class="d-flex align-items-center gap-1 {{ $class }}">
    @csrf
    <span class="visually-hidden">{{ __('common.switch_language') }}</span>
    <i class="bi bi-translate text-secondary" aria-hidden="true"></i>
    @foreach (config('eams.locales') as $code => $nativeName)
        <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}"
                @class(['btn btn-sm', 'btn-primary' => app()->getLocale() === $code, 'btn-outline-secondary' => app()->getLocale() !== $code])
                aria-pressed="{{ app()->getLocale() === $code ? 'true' : 'false' }}">
            {{ $nativeName }}
        </button>
    @endforeach
</form>
