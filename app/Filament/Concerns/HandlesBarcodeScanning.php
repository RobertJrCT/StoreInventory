<?php

namespace App\Filament\Concerns;

use App\Models\ProductPresentation;
use App\Models\Products;
use App\Models\Supplier;
use Filament\Actions\Action;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Wizard;
use Filament\Forms\Components\Wizard\Step;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

trait HandlesBarcodeScanning
{
    public static function makeBarcodeScanInput(): TextInput
    {
        return TextInput::make('barcodeScan')
            ->label('Escanear código de barras')
            ->placeholder('Escanea o escribe el código y presiona Enter (Atajo: F2 o Alt+B)')
            ->prefixIcon('heroicon-o-qr-code')
            ->suffix('F2')
            ->dehydrated(false)
            ->autofocus()
            ->visibleOn('create')
            ->extraInputAttributes([
                'x-on:keydown.enter.prevent' => '$wire.handleBarcodeScan($event.target.value); $event.target.value = \'\'',
                'x-on:barcode-scan-done.window' => '$nextTick(() => $el.focus())',
                'x-on:keydown.window' => "if ((event.key === 'F2' || (event.altKey && !event.ctrlKey && !event.metaKey && event.code === 'KeyB')) && !document.querySelector('.fi-modal-open')) { event.preventDefault(); \$el.scrollIntoView({ behavior: 'smooth', block: 'center' }); \$el.focus({ preventScroll: true }); \$el.select(); }",
                'autocomplete' => 'off',
            ]);
    }

    abstract protected function barcodeRepeaterKey(): string;

    abstract protected function buildBarcodeLine(ProductPresentation $presentation): ?array;

    abstract protected function incrementBarcodeLine(string $itemKey): bool;

    abstract protected function recalculateBarcodeTotals(): void;

    abstract protected function afterProductCreatedFromBarcode(ProductPresentation $presentation): void;

    protected function afterFill(): void
    {
        $presentationId = request()->integer('presentationId');

        if ($presentationId > 0) {
            $presentation = ProductPresentation::with('product')->find($presentationId);

            if ($presentation) {
                $this->addBarcodeLine($presentation, notify: false);
            }
        }
    }

    public function handleBarcodeScan(?string $code): void
    {
        $code = trim((string) $code);
        $this->data['barcodeScan'] = null;

        if ($code === '') {
            return;
        }

        $presentation = ProductPresentation::with('product')
            ->where('barcode', $code)
            ->first();

        if (! $presentation) {
            $this->mountAction('createProductFromBarcode', ['barcode' => $code]);

            return;
        }

        $repeaterKey = $this->barcodeRepeaterKey();
        $items = $this->data[$repeaterKey] ?? [];

        foreach ($items as $key => $item) {
            if ((int) ($item['presentationId'] ?? 0) === (int) $presentation->presentationId) {
                $this->mountAction('duplicateBarcode', [
                    'itemKey' => (string) $key,
                    'presentationId' => $presentation->presentationId,
                ]);

                return;
            }
        }

        $this->addBarcodeLine($presentation);
    }

    protected function addBarcodeLine(ProductPresentation $presentation, bool $notify = true): void
    {
        $line = $this->buildBarcodeLine($presentation);

        if (! $line) {
            $this->dispatch('barcode-scan-done');

            return;
        }

        $repeaterKey = $this->barcodeRepeaterKey();
        $items = $this->data[$repeaterKey] ?? [];

        $emptyKey = null;
        foreach ($items as $key => $item) {
            if (blank($item['productName'] ?? null) && blank($item['presentationId'] ?? null)) {
                $emptyKey = $key;
                break;
            }
        }

        if ($emptyKey !== null) {
            $this->data[$repeaterKey][$emptyKey] = $line;
        } else {
            $this->data[$repeaterKey][(string) Str::uuid()] = $line;
        }

        $this->recalculateBarcodeTotals();

        if ($notify) {
            $productName = $presentation->product?->productName ?? 'Producto';

            Notification::make()
                ->title('Producto agregado al detalle')
                ->body("{$productName} ({$presentation->presentationType}) se agregó correctamente.")
                ->success()
                ->send();
        }

        $this->dispatch('barcode-scan-done');
    }

    public function duplicateBarcodeAction(): Action
    {
        return Action::make('duplicateBarcode')
            ->modalHeading('Producto ya agregado')
            ->modalDescription(fn (array $arguments): string => 'Este producto ya está en el detalle. ¿Qué deseas hacer?')
            ->modalIcon('heroicon-o-question-mark-circle')
            ->modalSubmitActionLabel('Sumar 1 a la cantidad')
            ->modalCancelActionLabel('Cancelar')
            ->extraModalFooterActions(fn (Action $action): array => [
                $action->makeModalSubmitAction('newLine', arguments: ['mode' => 'newLine'])
                    ->label('Agregar nueva línea')
                    ->color('gray'),
            ])
            ->action(function (array $arguments): void {
                if (($arguments['mode'] ?? null) === 'newLine') {
                    $presentation = ProductPresentation::with('product')->findOrFail($arguments['presentationId']);
                    $this->addBarcodeLine($presentation);

                    return;
                }

                $itemKey = (string) $arguments['itemKey'];

                if ($this->incrementBarcodeLine($itemKey)) {
                    $this->recalculateBarcodeTotals();

                    $item = $this->data[$this->barcodeRepeaterKey()][$itemKey] ?? null;
                    if ($item) {
                        $presentation = ProductPresentation::with('product')->find($arguments['presentationId']);
                        $productName = $item['productName'] ?? $presentation?->product?->productName ?? 'Producto';
                        $presentationType = $item['presentationType'] ?? $presentation?->presentationType ?? '';
                        $newQty = (int) ($item['quantity'] ?? 1);
                        $label = $presentationType !== '' ? "{$productName} ({$presentationType})" : $productName;

                        Notification::make()
                            ->title('Cantidad actualizada en el detalle')
                            ->body("{$label} ahora tiene cantidad {$newQty}.")
                            ->success()
                            ->send();
                    }
                }

                $this->dispatch('barcode-scan-done');
            });
    }

    public function createProductFromBarcodeAction(): Action
    {
        return Action::make('createProductFromBarcode')
            ->modalHeading('Código no registrado')
            ->modalDescription(fn (array $arguments): HtmlString => new HtmlString(
                'El código <strong class="font-semibold text-gray-950 dark:text-white">' . e($arguments['barcode']) . '</strong> no está registrado.'
            ))
            ->modalWidth(MaxWidth::FourExtraLarge)
            ->modalSubmitActionLabel('Guardar')
            ->modalCancelActionLabel('Cancelar')
            ->fillForm(fn (array $arguments): array => [
                'barcode' => $arguments['barcode'],
                'mode' => 'new_product',
                'supplierIds' => [],
                'parentBarcode' => $arguments['barcode'],
                'subPresentations' => [],
                'epSubPresentations' => [],
            ])
            ->modifyWizardUsing(fn (Wizard $wizard): Wizard => $wizard
                ->nextAction(fn (FormAction $action): FormAction => $action->label('Siguiente'))
                ->previousAction(fn (FormAction $action): FormAction => $action->label('Atrás'))
            )
            ->steps([
                Step::make('Opción')
                    ->schema([
                        Hidden::make('barcode'),
                        Radio::make('mode')
                            ->label('¿Qué deseas hacer con este código?')
                            ->options([
                                'new_product' => 'Crear un producto nuevo',
                                'new_presentation' => 'Agregar como nueva presentación de un producto existente',
                                'existing_presentation' => 'Asignar a una presentación existente sin código',
                            ])
                            ->required(),
                    ]),
                Step::make('Datos')
                    ->schema([
                        Group::make([
                            Section::make('Información del producto')
                                ->schema([
                                    TextInput::make('productName')
                                        ->required()
                                        ->maxLength(255),
                                    TextInput::make('productDescription')
                                        ->required()
                                        ->maxLength(255),
                                    Select::make('supplierIds')
                                        ->label('Suppliers')
                                        ->options(fn () => Supplier::orderBy('supplierName')->pluck('supplierName', 'supplierId'))
                                        ->multiple()
                                        ->searchable()
                                        ->preload()
                                        ->columnSpanFull(),
                                ])->columns(2),
                            Section::make('Presentación y precio')
                                ->schema([
                                    TextInput::make('parentPresentationType')
                                        ->maxLength(255)
                                        ->required(),
                                    TextInput::make('parentPresentationPrice')
                                        ->prefix('$')
                                        ->numeric()
                                        ->required(),
                                    TextInput::make('parentBarcode')
                                        ->label('Barcode')
                                        ->maxLength(64)
                                        ->hint(fn (): HtmlString => new HtmlString(Blade::render(
                                            <<<'BLADE'
                                            <button
                                                type="button"
                                                aria-label="Información"
                                                x-data="{}"
                                                x-tooltip="{
                                                    content: @js('Por defecto tiene el código escaneado; muévelo a una subpresentación si corresponde a ella.'),
                                                    theme: $store.theme,
                                                    trigger: 'mouseenter click',
                                                }"
                                                class="inline-flex items-center justify-center text-gray-400 hover:text-gray-500 focus:outline-none dark:text-gray-500 dark:hover:text-gray-400"
                                            >
                                                <x-filament::icon
                                                    icon="heroicon-o-information-circle"
                                                    class="h-5 w-5"
                                                />
                                            </button>
                                            BLADE
                                        )))
                                        ->rule($this->barcodeUniqueRule())
                                        ->rule(function (Get $get) {
                                            return function (string $attribute, $value, \Closure $fail) use ($get): void {
                                                if (blank($value)) {
                                                    return;
                                                }
                                                $normalized = trim((string) $value);
                                                $subs = collect($get('subPresentations') ?? []);
                                                $duplicateInSub = $subs->contains(
                                                    fn ($sub): bool => filled($sub['barcode'] ?? null)
                                                        && trim((string) $sub['barcode']) === $normalized
                                                );
                                                if ($duplicateInSub) {
                                                    $fail('El código se repite en otra presentación de este producto.');
                                                }
                                            };
                                        }),
                                    Repeater::make('subPresentations')
                                        ->schema([
                                            TextInput::make('presentationType')
                                                ->required()
                                                ->maxLength(255),
                                            TextInput::make('barcode')
                                                ->label('Barcode')
                                                ->maxLength(64)
                                                ->distinct()
                                                ->rule($this->barcodeUniqueRule()),
                                            TextInput::make('presentationPrice')
                                                ->required()
                                                ->numeric(),
                                            TextInput::make('quantityPerParent')
                                                ->required()
                                                ->numeric()
                                                ->minValue(1)
                                                ->extraAttributes([
                                                    'inputmode' => 'numeric',
                                                    'onkeydown' => "if (!['Backspace','Tab','ArrowLeft','ArrowRight','Delete'].includes(event.key) && !/^[0-9]$/.test(event.key)) event.preventDefault();",
                                                ]),
                                        ])
                                        ->columns(4)
                                        ->defaultItems(0)
                                        ->reorderable()
                                        ->itemLabel(fn (array $state): ?string => $state['presentationType'] ?? 'Nueva presentación')
                                        ->addActionLabel('Agregar subpresentación')
                                        ->columnSpanFull(),
                                ])->columns(3),
                        ])
                            ->visible(fn (Get $get): bool => $get('mode') === 'new_product'),

                        Select::make('productId')
                            ->label('Product')
                            ->options(fn () => Products::orderBy('productName')->pluck('productName', 'productId'))
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn ($state, Get $get, Set $set) => $this->populateExistingProductPresentations($state ? (int) $state : null, (string) $get('barcode'), $set))
                            ->visible(fn (Get $get): bool => in_array($get('mode'), ['new_presentation', 'existing_presentation'], true)),

                        Section::make('Presentación y precio')
                            ->description('Arrastra (⇅) la nueva presentación a su posición en la cadena y ajusta "Quantity per parent" si la ubicas en medio. Usa ↑ si debe ser la nueva presentación principal.')
                            ->schema([
                                Hidden::make('epParentId'),
                                TextInput::make('epParentPresentationType')
                                    ->label('Parent presentation type')
                                    ->maxLength(255)
                                    ->required()
                                    ->rule(function (Get $get) {
                                        return function (string $attribute, $value, \Closure $fail) use ($get): void {
                                            if (blank($value)) {
                                                return;
                                            }
                                            $normalized = mb_strtolower(trim((string) $value));
                                            $subs = collect($get('epSubPresentations') ?? []);
                                            $dup = $subs->contains(
                                                fn ($sub): bool => filled($sub['presentationType'] ?? null)
                                                    && mb_strtolower(trim((string) $sub['presentationType'])) === $normalized
                                            );
                                            if ($dup) {
                                                $fail('Este producto ya tiene otra presentación con ese nombre.');
                                            }
                                        };
                                    }),
                                TextInput::make('epParentPresentationPrice')
                                    ->label('Parent presentation price')
                                    ->prefix('$')
                                    ->numeric()
                                    ->required(),
                                TextInput::make('epParentBarcode')
                                    ->label('Barcode')
                                    ->maxLength(64)
                                    ->rule($this->barcodeUniqueRuleForExistingProduct())
                                    ->rule(function (Get $get) {
                                        return function (string $attribute, $value, \Closure $fail) use ($get): void {
                                            if (blank($value)) {
                                                return;
                                            }
                                            $normalized = trim((string) $value);
                                            $subs = collect($get('epSubPresentations') ?? []);
                                            $duplicateInSub = $subs->contains(
                                                fn ($sub): bool => filled($sub['barcode'] ?? null)
                                                    && trim((string) $sub['barcode']) === $normalized
                                            );
                                            if ($duplicateInSub) {
                                                $fail('El código se repite en otra presentación de este producto.');
                                            }
                                        };
                                    }),
                                Repeater::make('epSubPresentations')
                                    ->label('Sub presentations')
                                    ->schema([
                                        Hidden::make('presentationId'),
                                        TextInput::make('presentationType')
                                            ->label('Presentation type')
                                            ->required()
                                            ->maxLength(255)
                                            ->distinct()
                                            ->live(onBlur: true),
                                        TextInput::make('barcode')
                                            ->label('Barcode')
                                            ->maxLength(64)
                                            ->distinct()
                                            ->rule($this->barcodeUniqueRuleForExistingProduct()),
                                        TextInput::make('presentationPrice')
                                            ->label('Presentation price')
                                            ->required()
                                            ->numeric(),
                                        TextInput::make('quantityPerParent')
                                            ->label('Quantity per parent')
                                            ->required()
                                            ->numeric()
                                            ->minValue(1)
                                            ->extraAttributes([
                                                'inputmode' => 'numeric',
                                                'onkeydown' => "if (!['Backspace','Tab','ArrowLeft','ArrowRight','Delete'].includes(event.key) && !/^[0-9]$/.test(event.key)) event.preventDefault();",
                                            ]),
                                    ])
                                    ->columns(4)
                                    ->defaultItems(0)
                                    ->reorderable()
                                    ->itemLabel(fn (array $state): string => filled($state['presentationType'] ?? null) ? (string) $state['presentationType'] : 'Nueva presentación')
                                    ->addActionLabel('Agregar subpresentación')
                                    ->deleteAction(fn (FormAction $action): FormAction => $action->hidden(
                                        fn (array $arguments, Repeater $component): bool => filled((($component->getState() ?? [])[$arguments['item']] ?? [])['presentationId'] ?? null)
                                    ))
                                    ->extraItemActions([
                                        FormAction::make('promoteToParent')
                                            ->label('Convertir en presentación principal')
                                            ->tooltip('Convertir en presentación principal')
                                            ->icon('heroicon-m-arrow-up-on-square')
                                            ->action(function (array $arguments, Repeater $component, Get $get, Set $set): void {
                                                $itemKey = $arguments['item'];
                                                $items = $component->getState() ?? [];
                                                $selected = $items[$itemKey] ?? null;

                                                if (! $selected) {
                                                    return;
                                                }

                                                unset($items[$itemKey]);

                                                $demotedParent = [
                                                    'presentationId' => $get('epParentId'),
                                                    'presentationType' => $get('epParentPresentationType'),
                                                    'barcode' => $get('epParentBarcode'),
                                                    'presentationPrice' => $get('epParentPresentationPrice'),
                                                    'quantityPerParent' => null,
                                                ];

                                                $newItems = [
                                                    (string) Str::uuid() => $demotedParent,
                                                    ...$items,
                                                ];

                                                $set('epParentId', $selected['presentationId'] ?? null);
                                                $set('epParentPresentationType', $selected['presentationType'] ?? null);
                                                $set('epParentPresentationPrice', $selected['presentationPrice'] ?? null);
                                                $set('epParentBarcode', $selected['barcode'] ?? null);
                                                $component->state($newItems);
                                                $component->callAfterStateUpdated();
                                            }),
                                    ])
                                    ->columnSpanFull(),
                            ])
                            ->columns(3)
                            ->visible(fn (Get $get): bool => $get('mode') === 'new_presentation' && filled($get('productId'))),

                        Select::make('presentationId')
                            ->label('Presentation')
                            ->options(function (Get $get): array {
                                $productId = $get('productId') ? (int) $get('productId') : null;
                                if (! $productId) {
                                    return [];
                                }

                                $options = [];
                                foreach ($this->getOrderedProductPresentations($productId) as $presentation) {
                                    if ($presentation->barcode === null) {
                                        $options[$presentation->presentationId] = $presentation->presentationType;
                                    }
                                }

                                return $options;
                            })
                            ->required()
                            ->helperText('Solo se listan presentaciones que aún no tienen código de barras.')
                            ->visible(fn (Get $get): bool => $get('mode') === 'existing_presentation'),
                    ]),
            ])
            ->action(fn (array $data) => $this->saveBarcodeRegistration($data));
    }

    protected function saveBarcodeRegistration(array $data): void
    {
        $scanned = trim((string) $data['barcode']);

        if (ProductPresentation::where('barcode', $scanned)->exists()) {
            Notification::make()
                ->title('Este código ya fue registrado')
                ->danger()
                ->send();
            $this->dispatch('barcode-scan-done');

            return;
        }

        $notificationTitle = 'Guardado';

        $presentation = DB::transaction(function () use ($data, $scanned, &$notificationTitle): ?ProductPresentation {
            switch ($data['mode']) {
                case 'new_product':
                    $product = Products::create([
                        'productName' => $data['productName'],
                        'productDescription' => $data['productDescription'],
                    ]);

                    if (! empty($data['supplierIds'])) {
                        $product->suppliers()->sync($data['supplierIds']);
                    }

                    $currentParent = ProductPresentation::create([
                        'productId' => $product->productId,
                        'parentId' => null,
                        'presentationType' => trim((string) $data['parentPresentationType']),
                        'quantityPerParent' => null,
                        'barcode' => filled($data['parentBarcode'] ?? null) ? trim((string) $data['parentBarcode']) : null,
                    ]);
                    $currentParent->recordPrice($data['parentPresentationPrice'], 'initial');

                    foreach (($data['subPresentations'] ?? []) as $sub) {
                        $currentParent = ProductPresentation::create([
                            'productId' => $product->productId,
                            'parentId' => $currentParent->presentationId,
                            'presentationType' => trim((string) $sub['presentationType']),
                            'quantityPerParent' => (int) $sub['quantityPerParent'],
                            'barcode' => filled($sub['barcode'] ?? null) ? trim((string) $sub['barcode']) : null,
                        ]);
                        $currentParent->recordPrice($sub['presentationPrice'], 'initial');
                    }

                    $notificationTitle = 'Producto creado';

                    return ProductPresentation::where('productId', $product->productId)
                        ->where('barcode', $scanned)
                        ->first();

                case 'existing_presentation':
                    $existing = ProductPresentation::where('productId', (int) $data['productId'])
                        ->whereNull('barcode')
                        ->findOrFail((int) $data['presentationId']);

                    $existing->update(['barcode' => $scanned]);
                    $notificationTitle = 'Código asignado a la presentación';

                    return $existing;

                case 'new_presentation':
                    $productId = (int) $data['productId'];

                    $nodes = [
                        [
                            'presentationId' => filled($data['epParentId'] ?? null) ? (int) $data['epParentId'] : null,
                            'presentationType' => trim((string) $data['epParentPresentationType']),
                            'barcode' => filled($data['epParentBarcode'] ?? null) ? trim((string) $data['epParentBarcode']) : null,
                            'presentationPrice' => $data['epParentPresentationPrice'],
                            'quantityPerParent' => null,
                        ],
                    ];

                    foreach (array_values($data['epSubPresentations'] ?? []) as $sub) {
                        $nodes[] = [
                            'presentationId' => filled($sub['presentationId'] ?? null) ? (int) $sub['presentationId'] : null,
                            'presentationType' => trim((string) $sub['presentationType']),
                            'barcode' => filled($sub['barcode'] ?? null) ? trim((string) $sub['barcode']) : null,
                            'presentationPrice' => $sub['presentationPrice'],
                            'quantityPerParent' => (int) $sub['quantityPerParent'],
                        ];
                    }

                    // Limpiar temporalmente barcode y parentId en las presentaciones existentes del producto
                    // para evitar colisiones transitorias de índice único o ciclos de FK al reordenar.
                    ProductPresentation::where('productId', $productId)->update([
                        'barcode' => null,
                        'parentId' => null,
                    ]);

                    $currentParentId = null;

                    foreach ($nodes as $index => $node) {
                        $attributes = [
                            'parentId' => $index === 0 ? null : $currentParentId,
                            'presentationType' => $node['presentationType'],
                            'barcode' => $node['barcode'],
                            'quantityPerParent' => $index === 0 ? null : $node['quantityPerParent'],
                        ];

                        if ($node['presentationId']) {
                            $record = ProductPresentation::where('productId', $productId)
                                ->findOrFail($node['presentationId']);
                            $record->update($attributes);
                        } else {
                            $record = ProductPresentation::create([
                                'productId' => $productId,
                                ...$attributes,
                            ]);
                        }

                        $record->recordPrice(
                            $node['presentationPrice'],
                            $node['presentationId'] ? 'manual' : 'initial'
                        );

                        $currentParentId = $record->presentationId;
                    }

                    $notificationTitle = 'Presentación agregada';

                    return ProductPresentation::where('productId', $productId)
                        ->where('barcode', $scanned)
                        ->first();

                default:
                    return null;
            }
        });

        Notification::make()
            ->title($notificationTitle)
            ->success()
            ->send();

        if ($presentation) {
            $this->afterProductCreatedFromBarcode($presentation->load('product'));
        } else {
            Notification::make()
                ->title('Guardado')
                ->body('El código escaneado no se asignó a ninguna presentación, por lo que no se agregó al detalle.')
                ->warning()
                ->send();
        }

        $this->dispatch('barcode-scan-done');
    }

    protected function populateExistingProductPresentations(?int $productId, string $scannedBarcode, Set $set): void
    {
        $set('presentationId', null);

        if (! $productId) {
            $set('epParentId', null);
            $set('epParentPresentationType', null);
            $set('epParentPresentationPrice', null);
            $set('epParentBarcode', null);
            $set('epSubPresentations', []);

            return;
        }

        $root = $this->barcodeChainRoot($productId);

        if (! $root) {
            $set('epParentId', null);
            $set('epParentPresentationType', '');
            $set('epParentPresentationPrice', null);
            $set('epParentBarcode', $scannedBarcode);
            $set('epSubPresentations', []);

            return;
        }

        $set('epParentId', $root->presentationId);
        $set('epParentPresentationType', $root->presentationType);
        $set('epParentPresentationPrice', $root->presentationPrice);
        $set('epParentBarcode', $root->barcode);

        $subs = [];
        $currentParentId = $root->presentationId;

        while ($child = ProductPresentation::with('latestPriceHistory')->where('parentId', $currentParentId)->first()) {
            $subs[(string) Str::uuid()] = [
                'presentationId' => $child->presentationId,
                'presentationType' => $child->presentationType,
                'barcode' => $child->barcode,
                'presentationPrice' => $child->presentationPrice,
                'quantityPerParent' => $child->quantityPerParent,
            ];
            $currentParentId = $child->presentationId;
        }

        // Nueva fila pre-agregada con el código escaneado
        $subs[(string) Str::uuid()] = [
            'presentationId' => null,
            'presentationType' => '',
            'barcode' => $scannedBarcode,
            'presentationPrice' => null,
            'quantityPerParent' => null,
        ];

        $set('epSubPresentations', $subs);
    }

    /**
     * @return array<int, ProductPresentation>
     */
    protected function getOrderedProductPresentations(int $productId): array
    {
        $all = ProductPresentation::with('latestPriceHistory')->where('productId', $productId)->get();

        if ($all->isEmpty()) {
            return [];
        }

        $byParent = $all->groupBy(fn (ProductPresentation $p) => $p->parentId ?? 'root');
        $ordered = [];
        $visited = [];

        $walk = function ($parentKey) use (&$walk, $byParent, &$ordered, &$visited): void {
            foreach ($byParent->get($parentKey, collect()) as $item) {
                if (isset($visited[$item->presentationId])) {
                    continue;
                }
                $visited[$item->presentationId] = true;
                $ordered[] = $item;
                $walk($item->presentationId);
            }
        };

        $walk('root');

        foreach ($all as $item) {
            if (! isset($visited[$item->presentationId])) {
                $ordered[] = $item;
            }
        }

        return $ordered;
    }

    protected function barcodeChainRoot(int $productId): ?ProductPresentation
    {
        return ProductPresentation::where('productId', $productId)
            ->whereNull('parentId')
            ->first();
    }

    protected function barcodeUniqueRuleForExistingProduct(): \Closure
    {
        return fn (Get $get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get): void {
            if (blank($value)) {
                return;
            }
            $productId = $get('productId') ?? $get('../../productId');
            $query = ProductPresentation::where('barcode', trim((string) $value));
            if ($productId) {
                $query->where('productId', '!=', (int) $productId);
            }
            if ($query->exists()) {
                $fail('Este código de barras ya está asignado a otro producto.');
            }
        };
    }

    protected function barcodeUniqueRule(): \Closure
    {
        return fn (): \Closure => function (string $attribute, $value, \Closure $fail): void {
            if (blank($value)) {
                return;
            }
            if (ProductPresentation::where('barcode', trim((string) $value))->exists()) {
                $fail('Este código de barras ya está asignado a otro producto.');
            }
        };
    }
}
