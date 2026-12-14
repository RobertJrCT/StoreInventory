@php
    $widgetData = [
        ...(property_exists($this, 'filters') ? ['filters' => $this->filters] : []),
        ...$this->getWidgetData(),
    ];

    $topWidgets = $this->getVisibleWidgets();
    $tabs = $this->getStockTabs();
    $currentTab = $this->getActiveStockTabKey($tabs);
    $chartWidgets = $this->getVisibleChartWidgets();
@endphp

<x-filament-panels::page class="fi-dashboard-page">
    @if (method_exists($this, 'filtersForm'))
        {{ $this->filtersForm }}
    @endif

    @if (! empty($topWidgets))
        <x-filament-widgets::widgets
            :columns="$this->getColumns()"
            :data="$widgetData"
            :widgets="$topWidgets"
        />
    @endif

    @if ($currentTab !== null)
        <div class="flex flex-col gap-y-6">
            <x-filament::tabs label="Vistas de alertas de stock">
                @foreach ($tabs as $tabKey => $tab)
                    <x-filament::tabs.item
                        :active="$currentTab === $tabKey"
                        :icon="$tab['icon']"
                        :badge="$tab['badge']"
                        :badge-color="$tab['badgeColor']"
                        :wire:click="'$set(\'activeTab\', ' . \Illuminate\Support\Js::from($tabKey) . ')'"
                    >
                        {{ $tab['label'] }}
                    </x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>

            <x-filament-widgets::widgets
                :columns="1"
                :data="$widgetData"
                :widgets="[$tabs[$currentTab]['widget']]"
            />
        </div>
    @endif

    @if (! empty($chartWidgets))
        <x-filament-widgets::widgets
            :columns="$this->getColumns()"
            :data="$widgetData"
            :widgets="$chartWidgets"
        />
    @endif
</x-filament-panels::page>
