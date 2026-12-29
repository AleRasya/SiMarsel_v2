{{-- Satu penjelasan untuk beberapa bagian yang kosong karena filter yang sama (resources/js/empties.js). --}}
<p x-data x-show="$store.empties.merged($el)" x-cloak {{ $attributes->merge(['class' => 'rounded-lg border border-line bg-soft px-4 py-2.5 text-sm text-muted']) }} role="status">Data tidak tersedia untuk filter yang dipilih.</p>
