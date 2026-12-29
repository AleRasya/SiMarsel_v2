{{-- Shown instead of the per-section errors when several sections of the page fail to load (resources/js/failures.js). --}}
<div x-data x-show="$store.failures.merged($el) && !$store.failures.sessionMerged($el)" x-cloak {{ $attributes->merge(['class' => 'flex flex-col gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between']) }} role="alert">
    <p class="text-sm text-red-700">Sebagian data belum bisa ditampilkan.</p>
    <button type="button" class="inline-flex h-9 shrink-0 items-center justify-center self-start rounded-lg border border-line bg-white px-3 text-sm font-semibold text-ink hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary sm:self-auto" @click="$store.failures.retryAll($el)">Coba Lagi</button>
</div>
{{-- Several sections got 401: one message and Login, no retry. --}}
<div x-data x-show="$store.failures.sessionMerged($el)" x-cloak {{ $attributes->merge(['class' => 'flex flex-col gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between']) }} role="alert">
    <p class="text-sm text-red-700">Sesi berakhir. Silakan login kembali.</p>
    <a href="{{ route('login') }}" class="inline-flex h-9 shrink-0 items-center justify-center self-start rounded-lg border border-line bg-white px-3 text-sm font-semibold text-ink hover:bg-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary sm:self-auto">Login</a>
</div>
