{{-- 6-digit one-time password input (numeric keypad, browser OTP autofill). --}}
@props(['name' => 'code'])

<div class="mb-3">
    <label for="{{ $name }}" class="form-label">{{ __('auth.otp.code') }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="text" inputmode="numeric" pattern="[0-9]*"
           maxlength="{{ (int) config('otp.length', 6) }}" autocomplete="one-time-code" required autofocus
           @class(['form-control form-control-lg text-center font-monospace', 'is-invalid' => $errors->has($name)])
           style="letter-spacing: .5em;" aria-describedby="{{ $name }}-help">
    <div id="{{ $name }}-help" class="form-text">{{ __('auth.otp.code_help') }}</div>
    <x-field-error :name="$name" />
</div>
