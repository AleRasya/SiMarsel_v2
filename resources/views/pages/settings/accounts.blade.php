@php
    $card = 'rounded-panel border border-line bg-surface shadow-sm';

    // Every role can read the account list; Admin and Manager can manage accounts.
    $canManageAccounts = auth()->user()->can('create', App\Models\Account::class);
@endphp

<div
    x-data="accountSettings(@js($roles), @js($divisions), @js($canManageAccounts), tab === 'accounts')"
    @organization-tab-changed.window="activate($event.detail)"
    class="min-w-0"
>
        <section class="{{ $card }} mt-6 p-5 sm:p-6" aria-labelledby="account-list-title" :aria-busy="loading">
            <div class="flex items-center justify-between gap-3">
                <h2 id="account-list-title" class="text-lg font-semibold text-ink">Daftar Akun</h2>

                @if ($canManageAccounts)
                    <button
                        type="button"
                        class="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-lg bg-primary-hover px-4 text-sm font-semibold text-white hover:bg-navy focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50"
                        x-ref="accountCreateButton" @click="openCreate()"
                    >
                        <x-icon name="plus" />
                        Tambah Akun
                    </button>
                @endif
            </div>

            <div x-data="{ rolesOpen: false }" x-show="!loading && !loadError" x-cloak class="mt-2 text-sm text-muted tabular-nums" role="group" aria-label="Ringkasan Akun">
                <p>
                    <span class="font-semibold text-ink" x-text="accountSummary.total"></span> akun ·
                    <span class="font-semibold text-ink" x-text="accountSummary.active"></span> aktif ·
                    <span class="font-semibold text-ink" x-text="accountSummary.inactive"></span> nonaktif ·
                    <button type="button" class="inline-flex items-center gap-1 font-semibold text-primary-hover underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary" :aria-expanded="rolesOpen" aria-controls="account-role-counts" @click="rolesOpen = !rolesOpen">
                        Rincian berdasarkan role
                        <x-icon name="chevron-down" class="size-4 transition-transform" ::class="rolesOpen && 'rotate-180'" />
                    </button>
                </p>
                <dl id="account-role-counts" x-show="rolesOpen" class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                    @foreach ($roles as $role)
                        <div class="flex min-w-0 gap-1">
                            <dt class="wrap-anywhere">{{ $role->name }}</dt>
                            <dd class="font-semibold text-ink" x-text="accountSummary.roleCounts[@js($role->code_role)] ?? 0"></dd>
                        </div>
                    @endforeach
                </dl>
            </div>

            @include('pages.settings.components.account-filter')
            @include('pages.settings.components.account-table', ['canManage' => $canManageAccounts])
        </section>

        @if ($canManageAccounts)
            @include('pages.settings.components.account-create-modal')
            @include('pages.settings.components.account-edit-modal')
            @include('pages.settings.components.account-delete-modal')
            @include('pages.settings.components.account-discard-modal')
        @endif
</div>
