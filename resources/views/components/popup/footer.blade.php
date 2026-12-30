{{-- Baris tombol di dalam isi modal (mis. di dalam <form>). Tombol utama paling kanan. --}}
<div {{ $attributes->class('mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end') }}>{{ $slot }}</div>
