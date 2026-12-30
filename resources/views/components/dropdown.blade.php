{{-- Animated dropdown (same motion as Create Konten). `model` is the Alpine property to set, `options` an expression returning [{ value, label }]. --}}
@props(['id', 'model', 'options', 'label', 'mobileUp' => false])

<div {{ $attributes->class('relative') }} x-data="{ ddOpen: false }" @click.outside="ddOpen = false" @keydown.escape="if (ddOpen) { $event.stopPropagation(); ddOpen = false; $refs.ddButton.focus() }" @focusout="if (!$el.contains($event.relatedTarget)) ddOpen = false">
    <button
        type="button"
        id="{{ $id }}"
        x-ref="ddButton"
        class="flex h-9 w-full items-center justify-between max-sm:h-11 gap-2 rounded-lg border border-line bg-white px-3 text-left text-sm text-ink focus-visible:outline-2 focus-visible:outline-primary active:scale-[0.98] transition-transform duration-150"
        :class="ddOpen && 'border-primary ring-2 ring-primary/20'"
        aria-haspopup="listbox"
        :aria-expanded="ddOpen.toString()"
        aria-label="{{ $label }}"
        @click="ddOpen = !ddOpen"
        @keydown.arrow-down.prevent="ddOpen = true; $nextTick(() => $refs.ddList.querySelector('button')?.focus())"
    >
        <span class="truncate" x-text="({{ $options }}).find((option) => option.value === {{ $model }})?.label ?? ''"></span>
        <x-icon name="chevron-down" class="size-4 shrink-0 text-label transition-transform duration-150" ::class="ddOpen && 'rotate-180'" />
    </button>

    <div
        x-ref="ddList"
        x-show="ddOpen"
        x-cloak
        x-transition:enter="transition ease-[cubic-bezier(0.16,1,0.3,1)] duration-150 origin-top-left"
        x-transition:enter-start="opacity-0 scale-[0.96] -translate-y-1"
        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
        x-transition:leave="transition ease-in duration-100 origin-top-left"
        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
        x-transition:leave-end="opacity-0 scale-[0.96] -translate-y-1"
        class="absolute left-0 z-40 {{ $mobileUp ? 'max-sm:bottom-full max-sm:mb-1.5 sm:mt-1.5' : 'mt-1.5' }} max-h-64 w-max max-w-72 min-w-full overflow-y-auto rounded-xl border border-line bg-white p-1.5 shadow-[0_12px_32px_rgba(23,33,43,0.14)]"
        role="listbox"
        aria-label="{{ $label }}"
    >
        <template x-for="option in ({{ $options }})" :key="option.value">
            <button
                type="button"
                role="option"
                class="flex w-full items-center justify-between gap-3 rounded-lg px-3 py-1.5 text-left text-sm transition-colors focus-visible:outline-2 focus-visible:outline-primary"
                :class="{{ $model }} === option.value ? 'bg-primary-soft font-semibold text-primary' : 'text-ink hover:bg-soft'"
                :aria-selected="({{ $model }} === option.value).toString()"
                @click="{{ $model }} = option.value; ddOpen = false; $refs.ddButton.focus()"
                @keydown.arrow-down.prevent="$el.nextElementSibling?.focus()"
                @keydown.arrow-up.prevent="$el.previousElementSibling?.focus()"
            >
                <span x-text="option.label"></span>
                <span aria-hidden="true" :class="{{ $model }} === option.value ? '' : 'invisible'">&check;</span>
            </button>
        </template>
    </div>
</div>
