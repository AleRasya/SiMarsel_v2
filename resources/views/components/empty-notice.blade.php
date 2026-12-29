{{-- Satu penjelasan untuk beberapa bagian yang kosong karena filter yang sama (resources/js/empties.js). --}}
<x-state-notice x-data tone="empty" show="$store.empties.merged($el)" message="'Data tidak tersedia untuk filter yang dipilih.'" {{ $attributes }} />
