@php
    $data = $this->getTreemapData();
    $filters = $this->getFilters();
@endphp

<x-filament-widgets::widget class="fi-wi-chart">
    <x-filament::section :description="$this->getDescription()" :heading="$this->getHeading()">
        @if ($filters)
            <x-slot name="headerEnd">
                <x-filament::input.wrapper
                    inline-prefix
                    wire:target="filter"
                    class="w-max sm:-my-2"
                >
                    <x-filament::input.select
                        inline-prefix
                        wire:model.live="filter"
                    >
                        @foreach ($filters as $value => $label)
                            <option value="{{ $value }}">
                                {{ $label }}
                            </option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </x-slot>
        @endif

        @if ($data['isEmpty'])
            <div
                class="flex w-full flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-gray-300 text-center text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400"
                style="height: 300px;"
            >
                <x-filament::icon
                    icon="heroicon-o-truck"
                    class="h-8 w-8 text-gray-400 dark:text-gray-500"
                />
                <span>No hay compras registradas para mostrar en este periodo.</span>
            </div>
        @else
            <div
                x-data="{
                    active: null,
                    tipX: 0,
                    tipY: 0,
                    updatePos(event) {
                        const rect = $refs.treemapBox.getBoundingClientRect();
                        this.tipX = Math.max(12, Math.min(rect.width - 12, event.clientX - rect.left));
                        this.tipY = Math.max(12, event.clientY - rect.top);
                    }
                }"
                x-ref="treemapBox"
                class="relative w-full select-none overflow-hidden rounded-lg"
                style="height: 300px;"
                @mouseleave="active = null"
            >
                @foreach ($data['items'] as $index => $item)
                    @php
                        $isLarge = $item['width'] >= 24 && $item['height'] >= 22;
                        $isMedium = ! $isLarge && $item['width'] >= 13 && $item['height'] >= 13;
                        $purchasesLabel = $item['purchasesCount'] === 1 ? '1 compra' : "{$item['purchasesCount']} compras";
                    @endphp

                    <div
                        tabindex="0"
                        class="absolute focus:outline-none"
                        style="left: {{ $item['left'] }}%; top: {{ $item['top'] }}%; width: {{ $item['width'] }}%; height: {{ $item['height'] }}%; padding: 2px;"
                        @mouseenter="active = @js([
                            'name' => $item['name'],
                            'amount' => '$' . number_format($item['amount'], 2),
                            'percentage' => $item['percentage'] . '%',
                            'purchases' => $purchasesLabel,
                            'color' => $item['color'],
                        ]); updatePos($event)"
                        @mousemove="updatePos($event)"
                        @focus="active = @js([
                            'name' => $item['name'],
                            'amount' => '$' . number_format($item['amount'], 2),
                            'percentage' => $item['percentage'] . '%',
                            'purchases' => $purchasesLabel,
                            'color' => $item['color'],
                        ])"
                        @blur="active = null"
                    >
                        <div
                            class="flex h-full w-full flex-col justify-between overflow-hidden rounded-lg p-2.5 text-white shadow-sm transition duration-150 hover:brightness-110"
                            style="background-color: {{ $item['color'] }};"
                        >
                            @if ($isLarge)
                                <div class="flex items-start justify-between gap-2">
                                    <span class="truncate text-sm font-semibold leading-tight">
                                        {{ $item['name'] }}
                                    </span>
                                    <span class="shrink-0 rounded bg-black/20 px-1.5 py-0.5 text-xs font-semibold">
                                        {{ $item['percentage'] }}%
                                    </span>
                                </div>
                                <div class="mt-auto">
                                    <div class="text-base font-bold leading-tight">
                                        ${{ number_format($item['amount'], 2) }}
                                    </div>
                                    <div class="text-xs text-white/85">
                                        {{ $purchasesLabel }}
                                    </div>
                                </div>
                            @elseif ($isMedium)
                                <span class="truncate text-xs font-semibold leading-tight">
                                    {{ $item['name'] }}
                                </span>
                                <span class="mt-auto truncate text-xs font-bold leading-tight">
                                    ${{ number_format($item['amount'], 2) }} ({{ $item['percentage'] }}%)
                                </span>
                            @endif
                        </div>
                    </div>
                @endforeach

                <div
                    x-cloak
                    x-show="active !== null"
                    x-transition.opacity.duration.100ms
                    class="pointer-events-none absolute z-20 rounded-lg bg-gray-900/95 px-3 py-2 text-xs text-white shadow-lg ring-1 ring-white/10"
                    :style="`left: ${tipX}px; top: ${Math.max(8, tipY - 68)}px; transform: translateX(-50%);`"
                >
                    <div class="flex items-center gap-1.5 font-semibold">
                        <span
                            class="inline-block h-2.5 w-2.5 shrink-0 rounded-sm"
                            :style="`background-color: ${active?.color ?? '#f59e0b'};`"
                        ></span>
                        <span x-text="active?.name"></span>
                    </div>
                    <div class="mt-1 text-gray-200">
                        <span class="font-bold" x-text="active?.amount"></span>
                        <span> · </span>
                        <span x-text="active?.percentage"></span>
                        <span> · </span>
                        <span x-text="active?.purchases"></span>
                    </div>
                </div>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
