{{-- Beberapa bagian gagal sekaligus: satu pesan halaman (resources/js/failures.js). Letakkan tepat di bawah filter halaman. --}}
<x-state-notice x-data show="$store.failures.merged($el) && !$store.failures.sessionMerged($el)" message="'Sebagian data belum bisa ditampilkan.'" retry="$store.failures.retryAll($el)" retry-when="true" login-when="false" {{ $attributes }} />
{{-- Beberapa bagian mendapat 401: satu pesan sesi berakhir dengan Login, tanpa Coba Lagi. --}}
<x-state-notice x-data show="$store.failures.sessionMerged($el)" message="'Sesi berakhir. Silakan login kembali.'" retry="$store.failures.retryAll($el)" retry-when="false" login-when="true" {{ $attributes }} />
