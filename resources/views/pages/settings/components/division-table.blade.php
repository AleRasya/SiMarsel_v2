<div class="mt-4">
    <p x-show="loading" role="status" class="py-8 text-center text-sm text-muted">Mengambil daftar divisi…</p>
    <x-failure-notice id="divisions" error="loadError" retry="fetchDivisions()" show="!loading" />
    <div x-show="!loading && !loadError && !filteredDivisions.length" class="rounded-lg border border-line px-4 py-8 text-center">
        <p class="text-sm font-medium text-ink" x-text="divisions.length ? 'Tidak ada divisi yang cocok.' : 'Belum ada divisi.'"></p>
        <p class="mt-1 text-sm text-muted" x-show="divisions.length" x-text="'Coba kata kunci lain atau atur ulang pencarian.'"></p>
        @if ($canManage)
            <button type="button" x-show="!divisions.length" class="mt-2 inline-flex min-h-11 items-center rounded-md px-3 text-sm font-semibold text-primary-hover hover:text-navy focus-visible:outline-2 focus-visible:outline-primary-hover" @click="openCreate()">Tambah Divisi Pertama</button>
        @endif
        <button type="button" x-show="divisions.length && search" class="mt-2 inline-flex min-h-11 items-center rounded-md px-3 text-sm font-semibold text-primary-hover hover:text-navy focus-visible:outline-2 focus-visible:outline-primary-hover" @click="search = ''">Atur Ulang Pencarian</button>
    </div>
</div>
<ul x-show="!loading && !loadError && filteredDivisions.length" class="mt-4 divide-y divide-line border-y border-line lg:hidden" aria-label="Daftar divisi">
    <template x-for="division in filteredDivisions" :key="division.id">
        <li class="space-y-3 py-4">
            <div class="min-w-0 wrap-anywhere">
                <p class="font-semibold text-ink" x-text="division.name"></p>
                <p class="mt-1 text-sm text-muted" x-text="division.code_division"></p>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-muted" x-text="division.accounts_count ? division.accounts_count + ' akun' : 'Belum ada anggota'"></p>
                @if ($canManage)
                    @include('pages.settings.components.division-actions')
                @endif
            </div>
        </li>
    </template>
</ul>
@php
    $columns = $canManage ? 4 : 3;
@endphp

<div x-show="!loading && !loadError && filteredDivisions.length" class="mt-4 hidden overflow-hidden rounded-lg border border-line lg:block">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[560px] text-left text-sm">
            <thead class="bg-soft text-xs font-semibold text-muted">
                <tr>
                    <th scope="col" class="px-4 py-3">Kode</th>
                    <th scope="col" class="px-4 py-3">Nama Divisi</th>
                    <th scope="col" class="px-4 py-3">Anggota</th>
                    @if ($canManage)
                        <th scope="col" class="px-4 py-3 text-right">Aksi</th>
                    @endif
                </tr>
            </thead>

            <tbody class="divide-y divide-line">
                <template x-for="division in filteredDivisions" :key="division.id">
                    <tr class="hover:bg-soft/60">
                        <td class="max-w-xs px-4 py-3 wrap-anywhere">
                            <span class="font-semibold text-ink" x-text="division.code_division"></span>
                        </td>
                        <td class="max-w-sm px-4 py-3 font-semibold text-ink wrap-anywhere" x-text="division.name"></td>
                        <td class="px-4 py-3">
                            <span x-text="division.accounts_count ? division.accounts_count + ' akun' : 'Belum ada anggota'" :class="division.accounts_count ? 'text-ink' : 'text-muted'"></span>
                        </td>
                        @if ($canManage)
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                @include('pages.settings.components.division-actions')
                            </td>
                        @endif
                    </tr>
                </template>

            </tbody>
        </table>
    </div>
</div>
