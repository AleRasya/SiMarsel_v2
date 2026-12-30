{{-- Server 422 message under its field; focusFirstFormError() finds it through data-field-error. --}}
<p data-field-error x-show="formErrors[{{ $key }}]" x-cloak class="mt-1 text-xs text-red-700" x-text="formErrors[{{ $key }}]"></p>
