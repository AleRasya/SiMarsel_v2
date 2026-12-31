{{-- Pemilih tanggal, bulan, atau tahun bergaya dropdown. `model` = ekspresi Alpine di komponen induk: YYYY-MM-DD (mode day), YYYY-MM (month), YYYY (year). --}}
@props(['id', 'model', 'disabled' => 'false', 'invalid' => 'false', 'change' => '', 'placeholder' => 'Pilih tanggal', 'clearable' => true, 'buttonClass' => '', 'iconEnd' => false, 'mode' => 'day', 'mobileUp' => false, 'inline' => false])

<div
    class="relative"
    x-data="datePicker({ get: () => {!! $model !!}, set: (value) => { {!! $model !!} = value; }, change: () => { {!! $change ?: 'null' !!}; }, mode: @js($mode), mobileUp: @js((bool) $mobileUp), inline: @js((bool) $inline) })"
    @keydown.escape="if (open) { $event.stopPropagation(); close(); $refs.trigger.focus(); }"
    @click.outside="close()"
>
    <button
        type="button"
        id="{{ $id }}"
        x-ref="trigger"
        class="{{ $buttonClass ?: 'h-9 rounded-lg px-3 max-sm:h-11' }} flex w-full items-center gap-2 border border-line bg-white text-left text-sm focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none disabled:cursor-not-allowed disabled:bg-soft disabled:text-muted"
        :class="({!! $invalid !!}) && 'border-red-500!'"
        :disabled="{!! $disabled !!}"
        aria-haspopup="dialog"
        :aria-expanded="open.toString()"
        @click="toggle()"
    >
        @unless ($iconEnd)<x-icon name="calendar" class="size-4 shrink-0 text-label" aria-hidden="true" />@endunless
        <span class="min-w-0 flex-1 truncate" :class="value ? 'text-ink' : 'text-label'" x-text="label || @js($placeholder)"></span>
        @if ($iconEnd)<x-icon name="calendar" class="size-4 shrink-0 text-label" aria-hidden="true" />@endif
    </button>

    <div
        x-show="open"
        x-cloak
        x-ref="panel"
        role="dialog"
        aria-label="{{ ['day' => 'Pilih tanggal', 'month' => 'Pilih bulan', 'year' => 'Pilih tahun'][$mode] ?? 'Pilih tanggal' }}"
        class="z-40 overflow-hidden rounded-[10px] border border-line bg-surface shadow-lg"
        :class="flow ? 'relative mt-1.5' : ['absolute', up ? 'bottom-full mb-1.5' : 'top-full mt-1.5']"
        :style="flow ? `width: ${panelWidth}px` : `left: ${offset}px; width: ${panelWidth}px`"
    >
        <div class="p-3">
            <div class="mb-2.5 flex items-center justify-between">
                <button type="button" class="inline-grid size-8 place-items-center rounded-md text-muted hover:bg-soft hover:text-ink focus-visible:outline-2 focus-visible:outline-primary max-sm:size-11" :aria-label="prevLabel" @click="shift(-1)">
                    <x-icon name="chevron-left" class="size-4" aria-hidden="true" />
                </button>
                <button type="button" class="min-h-8 rounded-md px-3 text-xs font-semibold text-ink hover:bg-soft focus-visible:outline-2 focus-visible:outline-primary disabled:pointer-events-none max-sm:min-h-11 max-sm:text-sm" aria-live="polite" :disabled="view === 'year'" @click="zoomOut()" x-text="title"></button>
                <button type="button" class="inline-grid size-8 place-items-center rounded-md text-muted hover:bg-soft hover:text-ink focus-visible:outline-2 focus-visible:outline-primary max-sm:size-11" :aria-label="nextLabel" @click="shift(1)">
                    <x-icon name="chevron-right" class="size-4" aria-hidden="true" />
                </button>
            </div>

            <div x-show="view === 'day'">
                <div class="mb-1.5 grid grid-cols-7 text-center text-[11px] font-medium text-muted" aria-hidden="true">
                    <span>Sn</span><span>Sl</span><span>Rb</span><span>Km</span><span>Jm</span><span>Sb</span><span>Mg</span>
                </div>

                <div class="grid grid-cols-7 gap-0.5 text-center text-xs tabular-nums">
                    <template x-for="blank in grid.lead" :key="'b' + blank"><span></span></template>
                    <template x-for="day in grid.days" :key="day">
                        <button
                            type="button"
                            class="relative inline-grid size-[34px] place-items-center rounded-lg focus-visible:outline-2 focus-visible:outline-primary max-sm:size-10"
                            :class="[isSelected(day) ? 'bg-primary font-bold text-white shadow-sm' : (isToday(day) ? 'font-semibold text-primary hover:bg-soft' : 'text-ink hover:bg-soft'), isToday(day) && 'after:absolute after:bottom-[3px] after:left-1/2 after:size-1 after:-translate-x-1/2 after:rounded-full after:bg-current']"
                            :aria-pressed="isSelected(day).toString()"
                            @click="pick(day)"
                            x-text="day"
                        ></button>
                    </template>
                </div>
            </div>

            <div x-show="view === 'month'" x-cloak class="grid grid-cols-3 gap-1 text-xs">
                <template x-for="(name, index) in monthsShort" :key="name">
                    <button
                        type="button"
                        class="relative h-9 rounded-lg focus-visible:outline-2 focus-visible:outline-primary max-sm:h-11"
                        :class="[isMonthSelected(index) ? 'bg-primary font-bold text-white shadow-sm' : (isThisMonth(index) ? 'font-semibold text-primary hover:bg-soft' : 'text-ink hover:bg-soft'), isThisMonth(index) && 'after:absolute after:bottom-[3px] after:left-1/2 after:size-1 after:-translate-x-1/2 after:rounded-full after:bg-current']"
                        :aria-pressed="isMonthSelected(index).toString()"
                        @click="pickMonth(index)"
                        x-text="name"
                    ></button>
                </template>
            </div>

            <div x-show="view === 'year'" x-cloak class="grid grid-cols-3 gap-1 text-xs tabular-nums">
                <template x-for="item in years" :key="item">
                    <button
                        type="button"
                        class="relative h-9 rounded-lg focus-visible:outline-2 focus-visible:outline-primary max-sm:h-11"
                        :class="[isYearSelected(item) ? 'bg-primary font-bold text-white shadow-sm' : (isThisYear(item) ? 'font-semibold text-primary hover:bg-soft' : 'text-ink hover:bg-soft'), isThisYear(item) && 'after:absolute after:bottom-[3px] after:left-1/2 after:size-1 after:-translate-x-1/2 after:rounded-full after:bg-current']"
                        :aria-pressed="isYearSelected(item).toString()"
                        @click="pickYear(item)"
                        x-text="item"
                    ></button>
                </template>
            </div>
        </div>

        <div class="flex items-center justify-between border-t border-line px-3 py-1 text-xs font-semibold max-sm:text-sm">
            @if ($clearable)
                <button type="button" class="min-h-9 rounded-md px-2 text-muted hover:text-ink disabled:opacity-0 max-sm:min-h-11" :disabled="!value" @click="clear()" x-text="clearLabel"></button>
            @else
                <span></span>
            @endif
            <button type="button" class="min-h-9 rounded-md px-2 text-primary hover:text-primary-hover max-sm:min-h-11" @click="today()" x-text="todayLabel"></button>
        </div>
    </div>
</div>
