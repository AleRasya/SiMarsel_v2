{{-- Server 422 message under its field; focusFirstFormError() focuses the field next to the first visible one. --}}
<p x-show="formErrors[{{ $key }}]" x-cloak class="mt-1 text-xs text-[#DC2626]" x-text="formErrors[{{ $key }}]"></p>
