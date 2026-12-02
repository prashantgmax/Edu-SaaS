{{-- Reason of a two-person request. --}}
<label for="{{ $id }}" class="form-label small mb-1">{{ __('approvals.reason') }}</label>
<textarea id="{{ $id }}" name="reason" rows="2" maxlength="2000" required @class(['form-control form-control-sm', 'is-invalid' => $errors->has('reason')])></textarea>
<x-field-error name="reason" />
