<?php

namespace App\Filament\Resources;

use App\Filament\Pages\WhatsAppInbox;
use App\Filament\Resources\OrderResource\Pages;
use App\Models\AdditionalFee;
use App\Models\Machine;
use App\Models\Order;
use App\Models\OrderAdditionalFee;
use App\Models\OrderMachineAssignment;
use App\Models\Promo;
use App\Models\Service;
use App\Services\LaundryMachineWorkflowService;
use App\Services\OrderDeletionService;
use App\Services\OrderQueueService;
use App\Services\OrderStaffService;
use App\Services\PaymentStatusService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $recordRouteKeyName = 'order_number';

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationLabel = 'Data Order Laundry';

    protected static ?string $pluralLabel = 'Data Order Laundry';

    protected static ?string $navigationGroup = 'Operasional Laundry';

    protected static ?int $navigationSort = 2;

    public static function getOrderDetailsUrl(Order $record): string
    {
        return static::getUrl(static::canEdit($record) ? 'edit' : 'view', ['record' => $record]);
    }

    public static function getDeleteDescription(Order $record): string
    {
        return 'Order '.$record->order_number.' atas nama '.$record->customer_name.' beserta rincian transaksi dan riwayat prosesnya akan dihapus permanen. Mesin yang terkait akan dilepas dari order ini. Tindakan ini tidak dapat dibatalkan.';
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Ringkasan Order')
                ->schema([
                    Infolists\Components\TextEntry::make('order_number')->label('Order ID')->copyable(),
                    Infolists\Components\TextEntry::make('queue_label')->label('Antrean')->placeholder('—'),
                    Infolists\Components\TextEntry::make('status')->label('Status Order')->badge()
                        ->formatStateUsing(fn (string $state): string => static::getOrderStatusOptions(true)[$state] ?? $state)
                        ->color(fn (string $state): string => match ($state) {
                            'ready', 'completed' => 'success',
                            'cancelled' => 'danger',
                            'washing', 'drying', 'ironing' => 'warning',
                            default => 'gray',
                        }),
                    Infolists\Components\TextEntry::make('operational_stage')->label('Tahap Operasional')
                        ->state(fn (Order $record): string => app(LaundryMachineWorkflowService::class)->getOperationalStageLabel($record)),
                    Infolists\Components\TextEntry::make('queued_at')->label('Waktu Order')->dateTime('d/m/Y H:i')
                        ->state(fn (Order $record): ?Carbon => $record->queued_at ?? $record->created_at),
                    Infolists\Components\TextEntry::make('estimated_ready_at')->label('Estimasi Selesai')->dateTime('d/m/Y H:i')->placeholder('Belum ditentukan'),
                ])->columns(['sm' => 2, 'lg' => 3]),
            Infolists\Components\Section::make('Data Pelanggan')
                ->schema([
                    Infolists\Components\TextEntry::make('customer_name')->label('Nama Pelanggan'),
                    Infolists\Components\TextEntry::make('customer_phone')->label('No. WhatsApp')
                        ->formatStateUsing(fn (string $state): string => app(OrderQueueService::class)->formatPhoneForDisplay($state))
                        ->url(fn (Order $record): ?string => static::resolveWhatsAppUrl($record)),
                    Infolists\Components\TextEntry::make('customer_address')->label('Alamat')->placeholder('—')->columnSpanFull(),
                ])->columns(2),
            Infolists\Components\Section::make('Rincian Transaksi')
                ->schema([
                    Infolists\Components\TextEntry::make('service.name')->label('Layanan')->placeholder('—'),
                    Infolists\Components\TextEntry::make('weight_kg')->label('Berat Cucian')->suffix(' kg'),
                    Infolists\Components\TextEntry::make('item_quantity')->label('Jumlah Item'),
                    Infolists\Components\TextEntry::make('promo.name')->label('Promo')->placeholder('—'),
                    Infolists\Components\TextEntry::make('subtotal')->label('Subtotal')->money('IDR', locale: 'id'),
                    Infolists\Components\TextEntry::make('additional_fee_total')->label('Biaya Tambahan')->money('IDR', locale: 'id'),
                    Infolists\Components\TextEntry::make('discount_amount')->label('Diskon')->money('IDR', locale: 'id'),
                    Infolists\Components\TextEntry::make('total_amount')->label('Total Akhir')->money('IDR', locale: 'id')->weight('semibold'),
                    Infolists\Components\TextEntry::make('intake_revision')->label('Revisi Penerimaan'),
                    Infolists\Components\TextEntry::make('payment_status')->label('Pembayaran')->badge()
                        ->formatStateUsing(fn (string $state): string => static::getPaymentStatusLabel($state))
                        ->color(fn (string $state): string => $state === Order::PAYMENT_PAID ? 'success' : 'gray'),
                    Infolists\Components\TextEntry::make('payment_details')->label('Detail Pembayaran')
                        ->state(fn (Order $record): string => static::getPaymentDetails($record))->columnSpanFull(),
                ])->columns(['sm' => 2, 'lg' => 3]),
            Infolists\Components\Section::make('Catatan & Penyelesaian')
                ->schema([
                    Infolists\Components\TextEntry::make('pickup_at')->label('Waktu Diterima')->dateTime('d/m/Y H:i')->placeholder('—'),
                    Infolists\Components\TextEntry::make('completed_at')->label('Waktu Selesai')->dateTime('d/m/Y H:i')->placeholder('—'),
                    Infolists\Components\TextEntry::make('notes')->label('Catatan')->placeholder('Tidak ada catatan')->columnSpanFull(),
                ])->columns(2),
            Infolists\Components\Section::make('Riwayat Order')
                ->description('Aktivitas, catatan, dan perubahan transaksi tercatat sesuai waktu kejadian.')
                ->schema([Infolists\Components\ViewEntry::make('history')->label('Aktivitas')->hiddenLabel()->view('filament.orders.history')->columnSpanFull()]),
        ]);
    }

    public static function form(Form $form): Form
    {
        return $form->schema(static::getFormSchema());
    }

    public static function getFormSchema(): array
    {
        return [
            Forms\Components\Section::make('Data Pelanggan')
                ->schema([
                    Forms\Components\TextInput::make('order_number')
                        ->label('Order ID')
                        ->visible(fn (?Order $record): bool => $record !== null)
                        ->disabled()
                        ->dehydrated()
                        ->required(fn (?Order $record): bool => $record !== null)
                        ->default(fn (): string => Order::generateUniqueOrderNumber())
                        ->helperText('Diisi otomatis oleh sistem.')
                        ->afterStateHydrated(function (Forms\Components\TextInput $component, ?Order $record): void {
                            $component->state($record?->order_number ?? Order::generateUniqueOrderNumber());
                        }),
                    Forms\Components\TextInput::make('customer_name')
                        ->label('Nama Pelanggan')
                        ->maxLength(255)
                        ->required(),
                    Forms\Components\TextInput::make('customer_phone')
                        ->label('No. WhatsApp / Telepon')
                        ->tel()
                        ->live(onBlur: true)
                        ->maxLength(30)
                        ->rule('regex:/^\\+?[0-9][0-9\\s().-]{7,28}$/')
                        ->required(),
                    Forms\Components\Textarea::make('customer_address')
                        ->label('Alamat')
                        ->rows(3)
                        ->columnSpanFull(),
                ])
                ->columns(2),

            Forms\Components\Section::make('Transaksi')
                ->schema([
                    Forms\Components\Select::make('service_id')
                        ->label('Layanan')
                        ->required(fn (): bool => auth()->user()?->isStaff() ?? false)
                        ->relationship('service', 'name', modifyQueryUsing: fn (Builder $query, ?Order $record): Builder => $query->where(fn (Builder $query): Builder => $query->where('is_active', true)->when($record?->service_id, fn (Builder $query, int $id): Builder => $query->orWhere('id', $id))))
                        ->searchable()
                        ->preload()
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::syncTransactionInputsWithService($get, $set)),

                    Forms\Components\Select::make('promo_id')
                        ->label('Promo')
                        ->options(fn (?Order $record): array => static::getPromoSelectOptions($record?->promo_id))
                        ->searchable()
                        ->preload()
                        ->live()
                        ->placeholder('Pilih promo yang aktif')
                        ->helperText(fn (Get $get): string => static::resolvePromoHelperText($get))
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateTotals($get, $set)),

                    Forms\Components\TextInput::make('weight_kg')
                        ->label('Berat Cucian (Kg)')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(999999)
                        ->default(0)
                        ->afterStateHydrated(function (Forms\Components\TextInput $component, ?Order $record): void {
                            if ($record !== null && ! static::serviceUsesWeight($record->service_id)) {
                                $component->state(0);
                            }
                        })
                        ->disabled(fn (Get $get): bool => ! static::serviceUsesWeight($get('service_id')))
                        ->dehydrated()
                        ->helperText(fn (Get $get): string => static::resolveWeightHelperText($get))
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateTotals($get, $set)),

                    Forms\Components\TextInput::make('item_quantity')
                        ->label('Jumlah Item')
                        ->numeric()
                        ->integer()
                        ->minValue(0)
                        ->maxValue(1000000)
                        ->default(0)
                        ->afterStateHydrated(function (Forms\Components\TextInput $component, ?Order $record): void {
                            if ($record !== null && ! static::serviceUsesItems($record->service_id)) {
                                $component->state(0);
                            }
                        })
                        ->disabled(fn (Get $get): bool => ! static::serviceUsesItems($get('service_id')))
                        ->dehydrated()
                        ->helperText(fn (Get $get): string => static::resolveItemHelperText($get))
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateTotals($get, $set)),

                    Forms\Components\Repeater::make('additional_fee_lines')
                        ->label('Biaya Tambahan')
                        ->columnSpanFull()
                        ->defaultItems(0)
                        ->addActionLabel('Tambah biaya tambahan')
                        ->itemLabel(fn (array $state): ?string => $state['fee_name'] ?? 'Biaya tambahan')
                        ->live()
                        ->reorderable(false)
                        ->schema([
                            Forms\Components\Select::make('additional_fee_id')
                                ->label('Biaya')
                                ->options(fn (Get $get): array => static::getAdditionalFeeSelectOptions(
                                    selectedId: $get('additional_fee_id'),
                                    selectedName: $get('fee_name'),
                                ))
                                ->searchable()
                                ->preload()
                                ->live()
                                ->required(fn (Get $get): bool => ! (bool) $get('is_legacy_snapshot'))
                                ->visible(fn (Get $get): bool => ! (bool) $get('is_legacy_snapshot'))
                                ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                ->afterStateUpdated(fn (Get $get, Set $set, $state) => static::hydrateAdditionalFeeLine($get, $set, $state)),
                            Forms\Components\Placeholder::make('legacy_fee_name_preview')
                                ->label('Biaya')
                                ->content(fn (Get $get): string => (string) ($get('fee_name') ?: '-'))
                                ->visible(fn (Get $get): bool => (bool) $get('is_legacy_snapshot')),
                            Forms\Components\Placeholder::make('fee_type_preview')
                                ->label('Jenis')
                                ->content(fn (Get $get): string => AdditionalFee::getFeeTypeLabel($get('fee_type'))),
                            Forms\Components\Placeholder::make('calculation_preview')
                                ->label('Perhitungan')
                                ->content(fn (Get $get): string => static::buildAdditionalFeeCalculationPreview($get))
                                ->columnSpan(['default' => 1, 'lg' => 2]),
                            Forms\Components\Hidden::make('fee_name'),
                            Forms\Components\Hidden::make('fee_type'),
                            Forms\Components\Hidden::make('fee_amount'),
                            Forms\Components\Hidden::make('fee_amount_per_kg'),
                            Forms\Components\Hidden::make('fee_amount_per_item'),
                            Forms\Components\Hidden::make('is_legacy_snapshot')
                                ->default(false),
                        ])
                        ->helperText('Pilih satu atau lebih biaya tambahan dari master data. Total tambahan dihitung otomatis sesuai jenis biaya, termasuk tarif gabungan kg + item.')
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::recalculateTotals($get, $set))
                        ->columns(['default' => 1, 'sm' => 2, 'lg' => 3]),

                    Forms\Components\TextInput::make('additional_fee_total')
                        ->label('Total Biaya Tambahan')
                        ->numeric()
                        ->prefix('Rp')
                        ->disabled()
                        ->dehydrated()
                        ->default(0)
                        ->helperText('Dihitung otomatis dari biaya tambahan yang dipilih.')
                        ->afterStateHydrated(fn (Forms\Components\TextInput $component, ?Order $record): mixed => $component->state(static::formatNumericInput($record?->additional_fee_total ?? 0))),

                    Forms\Components\TextInput::make('subtotal')
                        ->label('Subtotal')
                        ->prefix('Rp')
                        ->disabled()
                        ->default(0)
                        ->dehydrated()
                        ->afterStateHydrated(fn (Forms\Components\TextInput $component, ?Order $record): mixed => $component->state(static::formatNumericInput($record?->subtotal ?? 0))),

                    Forms\Components\TextInput::make('discount_amount')
                        ->label('Diskon')
                        ->prefix('Rp')
                        ->disabled()
                        ->default(0)
                        ->dehydrated()
                        ->afterStateHydrated(fn (Forms\Components\TextInput $component, ?Order $record): mixed => $component->state(static::formatNumericInput($record?->discount_amount ?? 0))),

                    Forms\Components\TextInput::make('total_amount')
                        ->label('Total Akhir')
                        ->prefix('Rp')
                        ->disabled()
                        ->default(0)
                        ->dehydrated()
                        ->afterStateHydrated(fn (Forms\Components\TextInput $component, ?Order $record): mixed => $component->state(static::formatNumericInput($record?->total_amount ?? 0))),
                ])
                ->columns(3),

            Forms\Components\Section::make('Antrean Laundry')
                ->schema([
                    Forms\Components\TextInput::make('queue_number')
                        ->label('Nomor Antrean')
                        ->disabled()
                        ->dehydrated()
                        ->default(fn (): int => app(OrderQueueService::class)->previewQueueNumber())
                        ->helperText('Diisi otomatis saat order dibuat.')
                        ->afterStateHydrated(function (Forms\Components\TextInput $component, ?Order $record): void {
                            $component->state(
                                $record?->queue_number ?? app(OrderQueueService::class)->previewQueueNumber()
                            );
                        }),
                    Forms\Components\Select::make('priority_level')
                        ->label('Prioritas Antrean')
                        ->options([
                            0 => 'Normal',
                            1 => 'Prioritas / Express',
                        ])
                        ->default(0)
                        ->disabled(fn (): bool => auth()->user()?->isStaff() ?? false)
                        ->helperText('Prioritas staff mengikuti layanan yang dipilih. Perubahan khusus dikelola owner.')
                        ->required(),
                    Forms\Components\TextInput::make('queued_at_preview')
                        ->label('Masuk Antrean')
                        ->disabled()
                        ->dehydrated(false)
                        ->default(fn (): string => now()->format('d/m/Y H:i'))
                        ->helperText('Mengikuti waktu lokal sistem saat order dibuat.')
                        ->afterStateHydrated(function (Forms\Components\TextInput $component, ?Order $record): void {
                            $component->state(($record?->queued_at ?? now())->format('d/m/Y H:i'));
                        }),
                    Forms\Components\DateTimePicker::make('estimated_ready_at')
                        ->label('Estimasi Selesai')
                        ->seconds(false)
                        ->disabled(fn (?Order $record): bool => $record === null)
                        ->dehydrated(fn (?Order $record): bool => $record !== null)
                        ->helperText(fn (?Order $record): string => $record === null
                            ? 'Ditentukan otomatis dari layanan saat order disimpan. Perubahan berikutnya melalui Ubah Estimasi Selesai.'
                            : 'Bisa disesuaikan jika ada perubahan proses. Alasan perubahan wajib dicatat.'),
                ])
                ->columns(2),

            Forms\Components\Section::make('Status & Catatan')
                ->schema([
                    Forms\Components\Select::make('status')
                        ->label('Status Order')
                        ->options(fn (?Order $record): array => $record !== null ? static::getOrderStatusOptions(true) : ['pending' => 'Pending', 'picked_up' => 'Sudah Diterima'])
                        ->default('pending')
                        ->required()
                        ->disabled(fn (?Order $record): bool => $record !== null)
                        ->dehydrated()
                        ->helperText('Untuk order yang sudah dibuat, status proses diubah lewat aksi operasional pada tabel order.'),

                    Forms\Components\Placeholder::make('payment_status_display')
                        ->label('Status Pembayaran')
                        ->content(fn (?Order $record): string => static::getPaymentStatusLabel(
                            $record?->payment_status ?? Order::PAYMENT_UNPAID
                        ))
                        ->helperText('Pembayaran hanya diubah melalui aksi pembayaran pada tabel order.'),

                    Forms\Components\Placeholder::make('payment_details_display')
                        ->label('Detail Pembayaran')
                        ->content(fn (?Order $record): string => static::getPaymentDetails($record)),

                    Forms\Components\DateTimePicker::make('pickup_at')
                        ->label('Waktu Diterima')
                        ->disabled()->dehydrated(false)
                        ->seconds(false),

                    Forms\Components\DateTimePicker::make('completed_at')
                        ->label('Waktu Selesai')
                        ->disabled()->dehydrated(false)
                        ->seconds(false),

                    Forms\Components\Textarea::make('notes')
                        ->label('Catatan')
                        ->rows(3)
                        ->columnSpanFull(),
                ])
                ->columns(2),
            Forms\Components\Hidden::make('snapshot_service_id')->default(fn (?Order $record) => $record?->service_id)->dehydrated(false),
            Forms\Components\Hidden::make('service_price_per_kg')->default(fn (?Order $record) => $record?->service_price_per_kg)->dehydrated(false),
            Forms\Components\Hidden::make('service_price_per_item')->default(fn (?Order $record) => $record?->service_price_per_item)->dehydrated(false),
            Forms\Components\Hidden::make('promo_snapshot')->default(fn (?Order $record) => $record?->promo_snapshot)->dehydrated(false),
            Forms\Components\Textarea::make('change_reason')->label('Alasan Perubahan')->required()
                ->maxLength(2000)->rows(2)->visible(fn (?Order $record): bool => $record !== null),
        ];
    }

    public static function getCorrectionSchema(Order $record): array
    {
        $schema = array_slice(static::getFormSchema(), 0, 2);
        $schema[0]->schema(array_values(array_filter($schema[0]->getChildComponents(), fn ($component): bool => $component->getName() !== 'order_number')));

        return array_merge($schema, [
            Forms\Components\Hidden::make('snapshot_service_id')->default($record->service_id)->dehydrated(false),
            Forms\Components\Hidden::make('service_price_per_kg')->default($record->service_price_per_kg)->dehydrated(false),
            Forms\Components\Hidden::make('service_price_per_item')->default($record->service_price_per_item)->dehydrated(false),
            Forms\Components\Hidden::make('promo_snapshot')->default($record->promo_snapshot)->dehydrated(false),
            Forms\Components\Hidden::make('expected_revision'),
            Forms\Components\Checkbox::make('phone_confirmed')->label('Nomor WhatsApp baru sudah dikonfirmasi dengan pelanggan')
                ->visible(fn (Get $get): bool => app(OrderQueueService::class)->normalizePhone($get('customer_phone') ?? '')
                    !== app(OrderQueueService::class)->normalizePhone($record->customer_phone)),
            Forms\Components\Placeholder::make('previous_total')->label('Total Sebelum Koreksi')->content(static::formatCurrency($record->total_amount))
                ->helperText('Total Akhir pada rincian transaksi menunjukkan tagihan setelah koreksi. Simpan dan berikan rincian revisi kepada pelanggan.'),
            Forms\Components\Textarea::make('reason')->label('Alasan Koreksi')->required()->maxLength(2000)->rows(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll(fn (Tables\Contracts\HasTable $livewire): ?string => ($livewire->getMountedTableAction() || $livewire->getMountedTableBulkAction()) ? null : '30s.visible')
            ->recordUrl(fn (Order $record): string => static::getOrderDetailsUrl($record))
            ->columns([
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => static::getOrderStatusOptions(true)[$state] ?? app(OrderQueueService::class)->getStatusLabel($state))
                    ->color(fn (string $state): string => match ($state) {
                        'ready', 'completed' => 'success',
                        'cancelled' => 'danger',
                        'washing', 'drying', 'ironing' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('operational_stage')
                    ->label('Tahap Operasional')
                    ->state(fn (Order $record): string => app(LaundryMachineWorkflowService::class)->getOperationalStageLabel($record))
                    ->badge()
                    ->color(fn (Order $record): string => app(LaundryMachineWorkflowService::class)->getOperationalStageColor($record))
                    ->toggleable(),
                Tables\Columns\TextColumn::make('queue_label')
                    ->label('Antrean')
                    ->state(fn (Order $record): string => $record->queue_label ?? '-')
                    ->badge()
                    ->color(fn (string $state): string => $state === '-' ? 'gray' : 'warning')
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        return $query
                            ->orderBy('queue_date', $direction)
                            ->orderBy('queue_number', $direction)
                            ->orderBy('id', $direction);
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $search = trim($search);
                        if (preg_match('/^(\d{8})-(\d+)$/', $search, $matches) === 1) {
                            if (! checkdate((int) substr($matches[1], 4, 2), (int) substr($matches[1], 6, 2), (int) substr($matches[1], 0, 4))) {
                                return $query->whereRaw('1 = 0');
                            }

                            $date = substr($matches[1], 0, 4).'-'.substr($matches[1], 4, 2).'-'.substr($matches[1], 6, 2);

                            return $query->whereDate('queue_date', $date)->where('queue_number', (int) $matches[2]);
                        }

                        if (! ctype_digit($search)) {
                            return $query->whereRaw('1 = 0');
                        }

                        return $query->where('queue_number', (int) $search);
                    }),
                Tables\Columns\TextColumn::make('order_number')
                    ->label('Order ID')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->copyMessage('Order ID berhasil disalin')
                    ->copyMessageDuration(1500)
                    ->tooltip('Klik untuk menyalin Order ID'),
                Tables\Columns\TextColumn::make('queued_at')
                    ->label('Waktu Order')
                    ->state(fn (Order $record): ?Carbon => $record->queued_at ?? $record->created_at)
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('customer_phone')
                    ->label('No. WhatsApp')
                    ->state(fn (Order $record): string => app(OrderQueueService::class)->formatPhoneForDisplay($record->customer_phone))
                    ->searchable()
                    ->url(fn (Order $record): ?string => static::resolveWhatsAppUrl($record))
                    ->tooltip('Klik untuk membuka chat pelanggan di WhatsApp panel admin'),
                Tables\Columns\TextColumn::make('customer_name')
                    ->label('Pelanggan')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('service.name')
                    ->label('Layanan')
                    ->sortable(),
                Tables\Columns\TextColumn::make('payment_status')
                    ->label('Pembayaran')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => static::getPaymentStatusLabel($state))
                    ->color(fn (string $state): string => match ($state) {
                        Order::PAYMENT_PAID => 'success',
                        Order::PAYMENT_CANCELLED => 'gray',
                        default => 'danger',
                    }),
                Tables\Columns\TextColumn::make('total_amount')
                    ->label('Total')
                    ->state(fn (Order $record): string => 'Rp '.number_format((float) $record->total_amount, 0, ',', '.'))
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status Order')
                    ->options(static::getOrderStatusOptions(true)),
                Tables\Filters\SelectFilter::make('payment_status')
                    ->label('Status Pembayaran')
                    ->options([
                        Order::PAYMENT_UNPAID => 'Belum Bayar',
                        Order::PAYMENT_PAID => 'Lunas',
                        Order::PAYMENT_CANCELLED => 'Dibatalkan',
                    ]),
                Tables\Filters\Filter::make('waiting_queue')
                    ->label('Antrean Menunggu')
                    ->query(fn (Builder $query): Builder => $query->waiting()),
                Tables\Filters\Filter::make('processing_queue')
                    ->label('Sedang Diproses')
                    ->query(fn (Builder $query): Builder => $query->processing()),
                Tables\Filters\Filter::make('ready_queue')
                    ->label('Siap Diambil')
                    ->query(fn (Builder $query): Builder => $query->ready()),
            ])
            ->groups([
                Group::make('customer_name')
                    ->label('Pelanggan')
                    ->titlePrefixedWithLabel(false)
                    ->collapsible()
                    ->getTitleFromRecordUsing(fn (Order $record): string => filled($record->customer_name) ? $record->customer_name : '-')
                    ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query->orderBy('customer_name', $direction)),
                Group::make('customer_phone')
                    ->label('No. WhatsApp')
                    ->titlePrefixedWithLabel(false)
                    ->collapsible()
                    ->getTitleFromRecordUsing(fn (Order $record): string => app(OrderQueueService::class)->formatPhoneForDisplay($record->customer_phone))
                    ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query->orderBy('customer_phone', $direction)),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('Detail')->icon('heroicon-o-eye'),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\DeleteAction::make()
                        ->label('Hapus')
                        ->modalHeading('Hapus order laundry?')
                        ->modalDescription(fn (Order $record): string => static::getDeleteDescription($record))
                        ->modalSubmitActionLabel('Hapus order')
                        ->modalCancelActionLabel('Batal')
                        ->successNotificationTitle('Order berhasil dihapus')
                        ->using(fn (Order $record): bool => app(OrderDeletionService::class)->delete($record, auth()->user())),
                    ...static::getOrderActions(Tables\Actions\Action::class),
                ])->label('Aksi')->icon('heroicon-o-ellipsis-horizontal')->iconButton()->tooltip('Aksi order')
                    ->extraAttributes(['aria-label' => 'Aksi order']),
            ])
            ->bulkActions([])
            ->defaultSort('queued_at', 'desc');
    }

    public static function getOrderActions(string $actionClass): array
    {
        $actions = [
            $actionClass::make('correct_intake')->label('Koreksi Data Penerimaan')->icon('heroicon-o-pencil-square')
                ->authorize('correctIntake')->visible(fn (Order $record): bool => $record->canCorrectIntake())
                ->modalHeading('Koreksi data penerimaan')->modalWidth('4xl')->modalSubmitActionLabel('Simpan koreksi')
                ->modalDescription('Koreksi tersedia sebelum cucian diproses dan pembayaran dicatat. Pastikan rincian perubahan telah disepakati dengan pelanggan.')
                ->fillForm(fn (Order $record): array => array_merge($record->only(OrderStaffService::INTAKE_FIELDS), [
                    'additional_fee_lines' => static::getAdditionalFeeLinesForForm($record),
                    'subtotal' => $record->subtotal, 'total_amount' => $record->total_amount,
                    'additional_fee_total' => $record->additional_fee_total, 'discount_amount' => $record->discount_amount,
                    'expected_revision' => $record->intake_revision,
                    'snapshot_service_id' => $record->service_id,
                    'service_price_per_kg' => $record->service_price_per_kg,
                    'service_price_per_item' => $record->service_price_per_item,
                    'promo_snapshot' => $record->promo_snapshot,
                ]))
                ->form(fn (Order $record): array => static::getCorrectionSchema($record))
                ->action(function (Order $record, array $data, $action): void {
                    try {
                        app(OrderStaffService::class)->correctIntake($record, auth()->user(), $data);
                        Notification::make()->title('Data penerimaan berhasil dikoreksi')->success()->send();
                    } catch (AuthorizationException) {
                        $record->refresh();
                        Notification::make()->title('Data penerimaan sudah terkunci')->body('Order telah diproses atau dibayar. Muat ulang detail dan hubungi owner untuk koreksi.')->warning()->send();
                    } catch (ValidationException $exception) {
                        $livewire = $action->getLivewire();
                        $form = $action instanceof Tables\Actions\Action ? $livewire->getMountedTableActionForm() : $livewire->getMountedActionForm();
                        $messages = [];
                        foreach ($exception->errors() as $key => $message) {
                            $field = str_starts_with($key, 'data.') ? substr($key, 5) : $key;
                            $messages[$form->getStatePath().'.'.$field] = $message;
                        }
                        throw ValidationException::withMessages($messages);
                    }
                }),
            $actionClass::make('add_note')->label('Tambah Catatan')->icon('heroicon-o-document-text')->authorize('addNote')
                ->form([Forms\Components\Textarea::make('note')->label('Catatan Cucian')->required()->maxLength(2000)->rows(4)
                    ->helperText('Catatan baru ditambahkan ke riwayat. Catatan sebelumnya tetap tersimpan.')])
                ->modalSubmitActionLabel('Tambah catatan')
                ->action(function (Order $record, array $data): void {
                    app(OrderStaffService::class)->addNote($record, auth()->user(), $data['note']);
                    Notification::make()->title('Catatan ditambahkan')->success()->send();
                }),
            $actionClass::make('change_estimate')->label('Ubah Estimasi Selesai')->icon('heroicon-o-clock')->authorize('changeEstimate')
                ->fillForm(fn (Order $record): array => ['estimate' => $record->estimated_ready_at])
                ->form([
                    Forms\Components\DateTimePicker::make('estimate')->label('Estimasi Selesai')->seconds(false)->required()->minDate(now()),
                    Forms\Components\Textarea::make('reason')->label('Alasan Perubahan')->required()->maxLength(2000)->rows(2),
                ])->modalSubmitActionLabel('Simpan estimasi')
                ->action(function (Order $record, array $data): void {
                    app(OrderStaffService::class)->changeEstimate($record, auth()->user(), $data['estimate'], $data['reason']);
                    Notification::make()->title('Estimasi selesai diperbarui')->body('Sampaikan perubahan estimasi kepada pelanggan melalui WhatsApp.')->success()->send();
                }),
            $actionClass::make('cancel_order')->label('Batalkan Order')->icon('heroicon-o-x-circle')->color('danger')->authorize('cancelOrder')
                ->visible(fn (Order $record): bool => in_array($record->status, Order::ACTIVE_STATUSES, true))
                ->modalDescription('Data transaksi dan riwayat tetap tersimpan. Mesin terkait akan dilepas. Koreksi atau pengembalian pembayaran dilakukan secara terpisah oleh owner.')
                ->form([Forms\Components\Textarea::make('reason')->label('Alasan Pembatalan')->required()->maxLength(2000)->rows(3)])
                ->modalSubmitActionLabel('Batalkan order')
                ->action(function (Order $record, array $data): void {
                    app(OrderStaffService::class)->cancel($record, auth()->user(), $data['reason']);
                    Notification::make()->title('Order dibatalkan')->success()->send();
                }),
            $actionClass::make('reopen_order')->label('Buka Kembali Order')->icon('heroicon-o-arrow-uturn-left')->authorize('reopenOrder')
                ->visible(fn (Order $record): bool => in_array($record->status, ['completed', 'cancelled'], true))
                ->modalDescription('Order selesai dikembalikan ke Siap Diambil. Order dibatalkan dikembalikan ke tahap penerimaan. Riwayat dan transaksi sebelumnya tetap tersimpan.')
                ->form([Forms\Components\Textarea::make('reason')->label('Alasan Membuka Kembali')->required()->maxLength(2000)->rows(3)])
                ->modalSubmitActionLabel('Buka kembali')
                ->action(function (Order $record, array $data): void {
                    app(OrderStaffService::class)->reopen($record, auth()->user(), $data['reason']);
                    Notification::make()->title('Order dibuka kembali')->success()->send();
                }),
            $actionClass::make('mark_paid')
                ->authorize('markPaid')
                ->label('Catat Pembayaran')
                ->modalHeading('Catat pembayaran')
                ->modalDescription(fn (Order $record): string => 'Tagihan '.static::formatCurrency($record->total_amount).' untuk '.$record->order_number.'. Catat setelah dana diterima atau diverifikasi.')
                ->modalSubmitActionLabel('Catat lunas')
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->visible(fn (Order $record): bool => $record->payment_status !== Order::PAYMENT_PAID
                    && auth()->user()?->can('markPaid', $record))
                ->form([
                    Forms\Components\Select::make('payment_method')
                        ->label('Metode Pembayaran')
                        ->options(fn (): array => collect(app(PaymentStatusService::class)->allowedPaymentMethods())
                            ->mapWithKeys(fn (string $method): array => [$method => $method])
                            ->all())
                        ->required()->live(),
                    Forms\Components\TextInput::make('payment_reference')
                        ->label('Referensi Pembayaran')
                        ->required(fn (Get $get): bool => filled($get('payment_method')) && $get('payment_method') !== 'Cash')
                        ->helperText('Untuk pembayaran non-tunai, isi nomor transaksi atau referensi bukti pembayaran.')
                        ->maxLength(255),
                    Forms\Components\Textarea::make('payment_note')
                        ->label('Catatan Pembayaran')
                        ->maxLength(2000)
                        ->rows(3),
                    Forms\Components\Checkbox::make('funds_confirmed')->label('Dana pembayaran sudah diterima atau diverifikasi')->accepted()->required(),
                ])
                ->action(function (array $data, Order $record): void {
                    static::runPaymentAction(
                        fn () => app(PaymentStatusService::class)->markPaid(
                            $record,
                            auth()->user(),
                            $data['payment_method'],
                            $data['payment_reference'] ?? null,
                            $data['payment_note'] ?? null,
                        ),
                        'Pembayaran ditandai lunas.',
                    );
                }),
            $actionClass::make('correct_payment')
                ->authorize('correctPayment')
                ->label('Koreksi Pembayaran')
                ->icon('heroicon-o-arrow-path')
                ->color('danger')
                ->visible(fn (Order $record): bool => auth()->user()?->can('correctPayment', $record))
                ->form([
                    Forms\Components\Select::make('payment_status')
                        ->label('Status Koreksi')
                        ->options([
                            Order::PAYMENT_UNPAID => 'Belum Bayar',
                            Order::PAYMENT_CANCELLED => 'Dibatalkan',
                        ])
                        ->required(),
                    Forms\Components\Textarea::make('reason')
                        ->label('Alasan Koreksi')
                        ->required()
                        ->maxLength(2000)
                        ->rows(3),
                ])
                ->action(function (array $data, Order $record): void {
                    static::runPaymentAction(
                        fn () => app(PaymentStatusService::class)->correct(
                            $record,
                            auth()->user(),
                            $data['payment_status'],
                            $data['reason'],
                        ),
                        'Pembayaran berhasil dikoreksi.',
                    );
                }),
            $actionClass::make('start_washing')
                ->authorize('processOrder')
                ->label('Mulai Cuci')
                ->icon('heroicon-o-play')
                ->color('warning')
                ->visible(fn (Order $record): bool => app(LaundryMachineWorkflowService::class)->canStartWashing($record))
                ->form([
                    Forms\Components\Select::make('machine_id')
                        ->label('Mesin Cuci')
                        ->options(fn (): array => static::getAvailableMachineOptions('cuci'))
                        ->searchable()
                        ->preload()
                        ->required(),
                    Forms\Components\TextInput::make('minutes')
                        ->label('Estimasi Proses (Menit)')
                        ->numeric()
                        ->minValue(1)
                        ->integer()->maxValue(10080)
                        ->default(fn (): int => app(LaundryMachineWorkflowService::class)->defaultMinutes(OrderMachineAssignment::PROCESS_WASHING))
                        ->required(),
                ])
                ->action(function (array $data, Order $record): void {
                    static::runWorkflowAction(
                        fn () => app(LaundryMachineWorkflowService::class)->startWashing(
                            $record,
                            Machine::query()->findOrFail($data['machine_id']),
                            (int) $data['minutes'],
                        ),
                        'Order mulai dicuci dan mesin berhasil dikunci.',
                    );
                }),
            $actionClass::make('finish_washing')
                ->authorize('processOrder')
                ->label('Selesai Cuci')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (Order $record): bool => app(LaundryMachineWorkflowService::class)->canFinishWashing($record))
                ->action(function (Order $record): void {
                    static::runWorkflowAction(
                        fn () => app(LaundryMachineWorkflowService::class)->finishActiveProcessForOrder($record, OrderMachineAssignment::PROCESS_WASHING),
                        'Proses cuci selesai. Mesin kembali tersedia.',
                    );
                }),
            $actionClass::make('start_drying')
                ->authorize('processOrder')
                ->label('Mulai Pengering')
                ->icon('heroicon-o-play')
                ->color('warning')
                ->visible(fn (Order $record): bool => app(LaundryMachineWorkflowService::class)->canStartDrying($record))
                ->form([
                    Forms\Components\Select::make('machine_id')
                        ->label('Mesin Pengering')
                        ->options(fn (): array => static::getAvailableMachineOptions('pengering'))
                        ->searchable()
                        ->preload()
                        ->required(),
                    Forms\Components\TextInput::make('minutes')
                        ->label('Estimasi Proses (Menit)')
                        ->numeric()
                        ->minValue(1)
                        ->integer()->maxValue(10080)
                        ->default(fn (): int => app(LaundryMachineWorkflowService::class)->defaultMinutes(OrderMachineAssignment::PROCESS_DRYING))
                        ->required(),
                ])
                ->action(function (array $data, Order $record): void {
                    static::runWorkflowAction(
                        fn () => app(LaundryMachineWorkflowService::class)->startDrying(
                            $record,
                            Machine::query()->findOrFail($data['machine_id']),
                            (int) $data['minutes'],
                        ),
                        'Order mulai dikeringkan dan mesin berhasil dikunci.',
                    );
                }),
            $actionClass::make('finish_drying')
                ->authorize('processOrder')
                ->label('Selesai Pengering')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (Order $record): bool => app(LaundryMachineWorkflowService::class)->canFinishDrying($record))
                ->action(function (Order $record): void {
                    static::runWorkflowAction(
                        fn () => app(LaundryMachineWorkflowService::class)->finishActiveProcessForOrder($record, OrderMachineAssignment::PROCESS_DRYING),
                        'Proses pengeringan selesai. Order masuk tahap setrika.',
                    );
                }),
            $actionClass::make('start_ironing')
                ->authorize('processOrder')
                ->label('Masuk Setrika')
                ->icon('heroicon-o-sparkles')
                ->color('info')
                ->requiresConfirmation()
                ->visible(fn (Order $record): bool => app(LaundryMachineWorkflowService::class)->canMoveToIroning($record))
                ->action(function (Order $record): void {
                    static::runWorkflowAction(
                        fn () => app(LaundryMachineWorkflowService::class)->moveToIroning($record),
                        'Order masuk tahap setrika.',
                    );
                }),
            $actionClass::make('mark_ready')
                ->authorize('processOrder')
                ->label('Siap Diambil')
                ->icon('heroicon-o-bell-alert')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (Order $record): bool => app(LaundryMachineWorkflowService::class)->canMarkReady($record))
                ->action(function (Order $record): void {
                    static::runWorkflowAction(
                        fn () => app(LaundryMachineWorkflowService::class)->markReady($record),
                        'Order ditandai siap diambil. Notifikasi WhatsApp dikirim jika konfigurasi aktif.',
                    );
                }),
            $actionClass::make('complete_order')
                ->authorize('processOrder')
                ->label('Serahkan & Selesaikan Order')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (Order $record): bool => app(LaundryMachineWorkflowService::class)->canComplete($record))
                ->modalHeading('Serahkan dan selesaikan order')
                ->form([
                    Forms\Components\Checkbox::make('handed_over')->label('Cucian sudah diserahkan kepada pelanggan')->accepted()->required(),
                    Forms\Components\Textarea::make('credit_reason')->label('Alasan Persetujuan Piutang')->required()->maxLength(2000)->rows(2)
                        ->visible(fn (Order $record): bool => $record->payment_status !== Order::PAYMENT_PAID)
                        ->helperText('Pembayaran tetap belum lunas. Alasan persetujuan owner disimpan dalam riwayat.'),
                ])
                ->action(function (Order $record, array $data): void {
                    static::runWorkflowAction(
                        fn () => app(LaundryMachineWorkflowService::class)->completeOrder($record, $data['credit_reason'] ?? null),
                        'Order selesai.',
                    );
                }),

        ];
        foreach ($actions as $action) {
            $action->after(fn (Order $record) => $record->refresh());
        }

        return $actions;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'create' => Pages\CreateOrder::route('/create'),
            'view' => Pages\ViewOrder::route('/{record}'),
            'edit' => Pages\EditOrder::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withQueuePosition()
            ->with(['service', 'paidBy', 'activeMachineAssignment.machine', 'latestMachineAssignment.machine']);
    }

    protected static function getAvailableMachineOptions(string $type): array
    {
        return Machine::query()
            ->active()
            ->where('type', $type)
            ->where('status', 'available')
            ->whereNull('current_order_id')
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    protected static function runWorkflowAction(\Closure $callback, string $successMessage): void
    {
        try {
            $callback();

            Notification::make()
                ->title($successMessage)
                ->success()
                ->send();
        } catch (\Throwable $exception) {
            Notification::make()
                ->title('Aksi operasional gagal')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    protected static function runPaymentAction(\Closure $callback, string $successMessage): void
    {
        try {
            $callback();

            Notification::make()
                ->title($successMessage)
                ->success()
                ->send();
        } catch (\Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('Aksi pembayaran gagal')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    protected static function getPaymentStatusLabel(?string $status): string
    {
        return match ($status) {
            Order::PAYMENT_PAID => 'Lunas',
            Order::PAYMENT_CANCELLED => 'Dibatalkan',
            default => 'Belum Bayar',
        };
    }

    protected static function getPaymentDetails(?Order $order): string
    {
        if ($order === null || $order->payment_status !== Order::PAYMENT_PAID) {
            return '-';
        }

        return collect([
            $order->payment_method,
            $order->paid_at?->format('d/m/Y H:i'),
            $order->paidBy?->name,
            $order->payment_reference,
        ])->filter()->implode(' · ');
    }

    public static function normalizeFormData(array $data, ?Order $record = null): array
    {
        return static::prepareFormDataForPersistence($data, $record)['data'];
    }

    public static function prepareFormDataForPersistence(array $data, ?Order $record = null): array
    {
        $queuedAt = $record?->queued_at ?? now();

        foreach (Order::PAYMENT_FIELDS as $paymentField) {
            unset($data[$paymentField]);
        }

        unset($data['change_reason'], $data['created_by'], $data['updated_by'], $data['intake_revision'], $data['agreed_subtotal']);
        if ($record === null) {
            unset($data['pickup_at'], $data['completed_at'], $data['queued_at'], $data['queue_date'], $data['queue_number']);
            $data['status'] = in_array($data['status'] ?? 'pending', Order::WAITING_STATUSES, true) ? ($data['status'] ?? 'pending') : 'pending';
        } else {
            foreach (['pickup_at', 'completed_at', 'queued_at', 'queue_date', 'queue_number'] as $field) {
                $data[$field] = $record->$field;
            }
        }
        $service = static::getSelectedService($data['service_id'] ?? $record?->service_id);
        if ($service !== null && ! $service->is_active && (int) $service->id !== (int) $record?->service_id) {
            throw ValidationException::withMessages(['data.service_id' => 'Layanan ini sudah tidak aktif. Pilih layanan yang tersedia.']);
        }
        $sameService = $record !== null && (int) $service?->id === (int) $record->service_id;
        $data['service_price_per_kg'] = $sameService ? ($record->service_price_per_kg ?? static::resolveLegacyServicePrice($record, $service, 'kg')) : $service?->price_per_kg;
        $data['service_price_per_item'] = $sameService ? ($record->service_price_per_item ?? static::resolveLegacyServicePrice($record, $service, 'item')) : $service?->price_per_item;
        if (auth()->user()?->isStaff()) {
            $data['priority_level'] = $record !== null && $sameService ? $record->priority_level : app(OrderQueueService::class)->inferPriorityLevel($service?->id);
        }
        $promo = filled($data['promo_id'] ?? null) ? Promo::find($data['promo_id']) : null;
        if (auth()->user()?->isStaff() && $promo !== null && (int) $promo->id !== (int) $record?->promo_id && ! $promo->isCurrent()) {
            throw ValidationException::withMessages(['data.promo_id' => 'Promo ini sudah tidak berlaku. Pilih promo aktif.']);
        }
        $data['promo_snapshot'] = $promo === null ? null
            : ($record !== null && (int) $record->promo_id === (int) $promo->id && $record->promo_snapshot !== null
                ? $record->promo_snapshot
                : ['id' => $promo->id, 'percent' => (int) $promo->discount_percent, 'min_weight' => (float) $promo->min_order_weight,
                    'min_items' => (int) $promo->min_order_items, 'eligible' => $promo->isCurrent()]);

        $data['order_number'] = $record?->order_number ?? (($data['order_number'] ?? '') ?: Order::generateUniqueOrderNumber());
        $data['status'] = $record?->status ?? ($data['status'] ?? 'pending');
        $data['source_channel'] = 'admin_panel';
        $data['verification_status'] = 'verified';
        $data['verification_code'] = null;
        $data['verified_at'] = $record?->verified_at ?? now();
        $data['pickup_type'] = 'dropoff';
        $data['requested_pickup_time'] = null;
        $data['raw_order_message'] = null;
        $data['weight_kg'] = (float) ($data['weight_kg'] ?? $record?->weight_kg ?? 0);
        $data['item_quantity'] = max((int) ($data['item_quantity'] ?? $record?->item_quantity ?? 0), 0);
        $data = static::normalizeTransactionInputsForService($data);
        if (auth()->user()?->isStaff() && ($service === null || ($data['weight_kg'] <= 0 && $data['item_quantity'] <= 0))) {
            throw ValidationException::withMessages(['data.weight_kg' => 'Isi berat atau jumlah item sesuai layanan yang dipilih.']);
        }
        if ($record === null && auth()->user()?->isStaff()) {
            $data['additional_fee_lines'] ??= [];
        }
        $data['queued_at'] = Carbon::parse($data['queued_at'] ?? $queuedAt)->format('Y-m-d H:i:s');
        $data['queue_date'] = Carbon::parse($data['queued_at'])->toDateString();
        $data['queue_number'] = $record?->queue_number ?? app(OrderQueueService::class)->previewQueueNumber($data['queue_date']);

        if (array_key_exists('additional_fee_lines', $data)) {
            $data['additional_fee_lines'] = static::resolveTrustedFeeLines($data['additional_fee_lines'], $record);
            $data['additional_fee_lines'] = static::normalizeAdditionalFeeLines(
                $data['additional_fee_lines'] ?? [],
                $data['weight_kg'],
                $data['item_quantity'],
            );
        }

        if ($record !== null && collect(['service_id', 'weight_kg', 'item_quantity'])->every(fn ($field): bool => (string) ($data[$field] ?? $record->$field) === (string) $record->$field
            || (is_numeric($data[$field] ?? null) && (float) $data[$field] === (float) $record->$field))) {
            $data['agreed_subtotal'] = (float) $record->subtotal;
        }
        $totals = static::calculateTotalsValues($data);
        unset($data['agreed_subtotal']);
        if ($record !== null) {
            $sameInputs = collect(['service_id', 'promo_id', 'weight_kg', 'item_quantity'])
                ->every(fn (string $field): bool => (string) (array_key_exists($field, $data) ? $data[$field] : $record->$field) === (string) $record->$field
                    || (is_numeric($data[$field] ?? null) && (float) $data[$field] === (float) $record->$field));
            $sameFees = ! array_key_exists('additional_fee_lines', $data)
                || $data['additional_fee_lines'] === static::normalizeAdditionalFeeLines(
                    static::getAdditionalFeeLinesForForm($record), $record->weight_kg, $record->item_quantity,
                );
            if ($sameInputs && $sameFees) {
                // Editing contact details/notes must retain the agreed transaction, even after master prices change.
                foreach (array_keys($totals) as $field) {
                    $totals[$field] = (float) $record->$field;
                }
            } elseif ($record->payment_status === Order::PAYMENT_PAID) {
                throw ValidationException::withMessages([
                    'data.service_id' => 'Transaksi sudah lunas. Pemilik perlu mengoreksi pembayaran sebelum mengubah rincian tagihan.',
                ]);
            }
        }
        $data = array_merge($data, $totals);

        $additionalFeeLines = $data['additional_fee_lines'] ?? [];
        unset($data['additional_fee_lines']);

        return [
            'data' => app(OrderQueueService::class)->prepareOrderData($data, $record),
            'additional_fee_lines' => $additionalFeeLines,
        ];
    }

    public static function recalculateTotals(Get $get, Set $set): void
    {
        $totals = static::calculateTotalsValues([
            'service_id' => $get('service_id'),
            'promo_id' => $get('promo_id'),
            'weight_kg' => $get('weight_kg'),
            'item_quantity' => $get('item_quantity'),
            'additional_fee_total' => $get('additional_fee_total'),
            'additional_fee_lines' => $get('additional_fee_lines'),
            'service_price_per_kg' => (int) $get('snapshot_service_id') === (int) $get('service_id') ? $get('service_price_per_kg') : null,
            'service_price_per_item' => (int) $get('snapshot_service_id') === (int) $get('service_id') ? $get('service_price_per_item') : null,
            'promo_snapshot' => $get('promo_snapshot'),
        ]);

        $set('additional_fee_total', $totals['additional_fee_total']);
        $set('subtotal', $totals['subtotal']);
        $set('discount_amount', $totals['discount_amount']);
        $set('total_amount', $totals['total_amount']);
    }

    protected static function resolveLegacyServicePrice(Order $record, ?Service $service, string $basis): ?float
    {
        if ($basis === 'kg' && $record->weight_kg > 0 && $record->item_quantity === 0) {
            return round((float) $record->subtotal / (float) $record->weight_kg, 2);
        }
        if ($basis === 'item' && $record->item_quantity > 0 && (float) $record->weight_kg === 0.0) {
            return round((float) $record->subtotal / $record->item_quantity, 2);
        }

        return $basis === 'kg' ? $service?->price_per_kg : $service?->price_per_item;
    }

    protected static function resolveTrustedFeeLines(array $lines, ?Order $record): array
    {
        $snapshots = static::getAdditionalFeeLinesForForm($record);

        return array_map(function (array $line) use ($snapshots): array {
            $id = filled($line['additional_fee_id'] ?? null) ? (int) $line['additional_fee_id'] : null;
            foreach ($snapshots as $snapshot) {
                if (($id !== null && $id === (int) $snapshot['additional_fee_id'])
                    || ($id === null && empty($snapshot['additional_fee_id']) && ($line['fee_name'] ?? '') === $snapshot['fee_name'])) {
                    return $snapshot;
                }
            }
            $fee = $id === null ? null : AdditionalFee::find($id);
            if ($fee === null || ! $fee->is_active) {
                throw ValidationException::withMessages(['data.additional_fee_lines' => 'Biaya tambahan harus dipilih dari master data yang aktif.']);
            }

            return ['additional_fee_id' => $id];
        }, array_values($lines));
    }

    public static function syncTransactionInputsWithService(Get $get, Set $set): void
    {
        $service = static::getSelectedService($get('service_id'));

        if ($service === null || (float) $service->price_per_kg <= 0) {
            $set('weight_kg', 0);
        }

        if ($service === null || (float) $service->price_per_item <= 0) {
            $set('item_quantity', 0);
        }
        if (auth()->user()?->isStaff()) {
            $set('priority_level', app(OrderQueueService::class)->inferPriorityLevel($service?->id));
        }

        static::recalculateTotals($get, $set);
    }

    protected static function serviceUsesWeight(int|string|null $serviceId): bool
    {
        $service = static::getSelectedService($serviceId);

        return $service !== null && (float) $service->price_per_kg > 0;
    }

    protected static function serviceUsesItems(int|string|null $serviceId): bool
    {
        $service = static::getSelectedService($serviceId);

        return $service !== null && (float) $service->price_per_item > 0;
    }

    protected static function resolveWeightHelperText(Get $get): string
    {
        $service = static::getSelectedService($get('service_id'));

        if ($service === null) {
            return 'Pilih layanan terlebih dahulu sebelum mengisi berat cucian.';
        }

        if ((float) $service->price_per_kg <= 0) {
            return 'Layanan ini tidak memakai hitungan per kg, jadi berat cucian dikunci 0.';
        }

        return 'Aktif karena layanan ini memiliki Harga/Kg '.static::formatCurrency($service->price_per_kg).'.';
    }

    protected static function resolveItemHelperText(Get $get): string
    {
        $service = static::getSelectedService($get('service_id'));

        if ($service === null) {
            return 'Pilih layanan terlebih dahulu sebelum mengisi jumlah item.';
        }

        if ((float) $service->price_per_item <= 0) {
            return 'Layanan ini tidak memakai hitungan per item, jadi jumlah item dikunci 0.';
        }

        return 'Aktif karena layanan ini memiliki Harga/Item '.static::formatCurrency($service->price_per_item).'.';
    }

    public static function getAdditionalFeeLinesForForm(?Order $record): array
    {
        if ($record === null) {
            return [];
        }

        $additionalFees = $record->relationLoaded('additionalFees')
            ? $record->additionalFees
            : $record->additionalFees()->get();

        if ($additionalFees->isNotEmpty()) {
            return $additionalFees
                ->map(function (OrderAdditionalFee $additionalFee): array {
                    return [
                        'additional_fee_id' => $additionalFee->additional_fee_id,
                        'fee_name' => $additionalFee->fee_name,
                        'fee_type' => $additionalFee->fee_type,
                        'fee_amount' => (float) $additionalFee->unit_amount,
                        'fee_amount_per_kg' => (float) $additionalFee->unit_amount_per_kg,
                        'fee_amount_per_item' => (float) $additionalFee->unit_amount_per_item,
                        'calculation_basis' => (float) $additionalFee->calculation_basis,
                        'calculation_basis_kg' => (float) $additionalFee->calculation_basis_kg,
                        'calculation_basis_item' => (float) $additionalFee->calculation_basis_item,
                        'calculated_total' => (float) $additionalFee->calculated_total,
                        'is_legacy_snapshot' => $additionalFee->additional_fee_id === null,
                    ];
                })
                ->values()
                ->all();
        }

        if ((float) $record->additional_fee_total <= 0) {
            return [];
        }

        return [[
            'additional_fee_id' => null,
            'fee_name' => 'Biaya tambahan lama',
            'fee_type' => AdditionalFee::TYPE_FIXED,
            'fee_amount' => (float) $record->additional_fee_total,
            'fee_amount_per_kg' => 0,
            'fee_amount_per_item' => 0,
            'calculation_basis' => 1,
            'calculation_basis_kg' => 0,
            'calculation_basis_item' => 0,
            'calculated_total' => (float) $record->additional_fee_total,
            'is_legacy_snapshot' => true,
        ]];
    }

    public static function syncAdditionalFeeSnapshots(Order $order, array $lines): void
    {
        $normalizedLines = static::normalizeAdditionalFeeLines(
            $lines,
            (float) $order->weight_kg,
            (int) $order->item_quantity,
        );

        $order->additionalFees()->delete();

        if ($normalizedLines === []) {
            return;
        }

        $payload = [];

        foreach (array_values($normalizedLines) as $index => $line) {
            $payload[] = [
                'additional_fee_id' => $line['additional_fee_id'],
                'fee_name' => $line['fee_name'],
                'fee_type' => $line['fee_type'],
                'unit_amount' => $line['fee_amount'],
                'unit_amount_per_kg' => $line['fee_amount_per_kg'],
                'unit_amount_per_item' => $line['fee_amount_per_item'],
                'calculation_basis' => $line['calculation_basis'],
                'calculation_basis_kg' => $line['calculation_basis_kg'],
                'calculation_basis_item' => $line['calculation_basis_item'],
                'calculated_total' => $line['calculated_total'],
                'sort_order' => $index + 1,
            ];
        }

        $order->additionalFees()->createMany($payload);
    }

    protected static function calculateTotalsValues(array $data): array
    {
        $data = static::normalizeTransactionInputsForService($data);
        $weight = (float) ($data['weight_kg'] ?? 0);
        $itemQuantity = max((int) ($data['item_quantity'] ?? 0), 0);
        $additionalFeeLines = null;

        if (array_key_exists('additional_fee_lines', $data)) {
            $additionalFeeLines = static::normalizeAdditionalFeeLines(
                $data['additional_fee_lines'] ?? [],
                $weight,
                $itemQuantity,
            );
        }

        $additionalFeeTotal = $additionalFeeLines !== null
            ? static::sumAdditionalFeeLines($additionalFeeLines)
            : (float) ($data['additional_fee_total'] ?? 0);

        $service = isset($data['service_id']) ? Service::find($data['service_id']) : null;
        $promo = isset($data['promo_id']) ? Promo::find($data['promo_id']) : null;

        $subtotal = 0;

        if ($service !== null) {
            $subtotal += max($weight, 0) * (float) ($data['service_price_per_kg'] ?? $service->price_per_kg);
            $subtotal += $itemQuantity * (float) ($data['service_price_per_item'] ?? $service->price_per_item);
        }

        $subtotal = (float) ($data['agreed_subtotal'] ?? $subtotal);
        $snapshot = $data['promo_snapshot'] ?? null;
        if ($snapshot !== null && (int) ($snapshot['id'] ?? 0) === (int) ($data['promo_id'] ?? 0)) {
            $discountAmount = ($snapshot['eligible'] ?? false) && $weight >= ($snapshot['min_weight'] ?? 0)
                && $itemQuantity >= ($snapshot['min_items'] ?? 0)
                ? $subtotal * (min(max((int) $snapshot['percent'], 0), 100) / 100) : 0;
        } else {
            $discountAmount = $promo?->isCurrent(Carbon::parse($data['queued_at'] ?? now()))
                ? static::resolvePromoDiscountAmount($promo, $subtotal, $weight, $itemQuantity) : 0;
        }

        $totalAmount = max($subtotal + $additionalFeeTotal - $discountAmount, 0);

        return [
            'additional_fee_total' => round($additionalFeeTotal, 2),
            'subtotal' => round($subtotal, 2),
            'discount_amount' => round($discountAmount, 2),
            'total_amount' => round($totalAmount, 2),
        ];
    }

    protected static function getSelectedService(int|string|null $serviceId): ?Service
    {
        if (blank($serviceId)) {
            return null;
        }

        return Service::query()->find($serviceId);
    }

    protected static function normalizeTransactionInputsForService(array $data): array
    {
        $service = static::getSelectedService($data['service_id'] ?? null);

        if ($service === null || (float) $service->price_per_kg <= 0) {
            $data['weight_kg'] = 0;
        }

        return $data;
    }

    protected static function resolvePromoDiscountAmount(
        ?Promo $promo,
        float $subtotal,
        float $weightKg,
        int $itemQuantity,
    ): float {
        if ($promo === null || (int) $promo->discount_percent <= 0) {
            return 0;
        }

        if (! $promo->meetsMinimumWeight($weightKg) || ! $promo->meetsMinimumItems($itemQuantity)) {
            return 0;
        }

        return $subtotal * (min((int) $promo->discount_percent, 100) / 100);
    }

    protected static function getPromoSelectOptions(int|string|null $selectedId = null): array
    {
        $options = Promo::query()
            ->current()
            ->orderByDesc('discount_percent')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Promo $promo): array => [
                $promo->id => static::buildPromoOptionLabel($promo),
            ])
            ->all();

        $selectedId = filled($selectedId) ? (int) $selectedId : null;

        if (($selectedId !== null) && (! array_key_exists($selectedId, $options))) {
            $selectedPromo = Promo::query()->find($selectedId);

            if ($selectedPromo !== null) {
                $options[$selectedId] = static::buildPromoOptionLabel($selectedPromo);
            }
        }

        return $options;
    }

    protected static function buildPromoOptionLabel(Promo $promo): string
    {
        return sprintf(
            '%s - %s%% (%s)',
            $promo->name,
            (int) $promo->discount_percent,
            $promo->getRequirementSummary(),
        );
    }

    protected static function normalizeAdditionalFeeLines(array $lines, float|int|string $weightKg, int|string $itemQuantity): array
    {
        $normalizedLines = [];
        $selectedIds = [];

        foreach (array_values($lines) as $line) {
            if (! is_array($line)) {
                continue;
            }

            $additionalFeeId = filled($line['additional_fee_id'] ?? null)
                ? (int) $line['additional_fee_id']
                : null;

            if (($additionalFeeId !== null) && in_array($additionalFeeId, $selectedIds, true)) {
                continue;
            }

            $feeName = trim((string) ($line['fee_name'] ?? ''));
            $feeType = $line['fee_type'] ?? null;
            $feeAmount = $line['fee_amount'] ?? null;
            $feeAmountPerKg = $line['fee_amount_per_kg'] ?? null;
            $feeAmountPerItem = $line['fee_amount_per_item'] ?? null;

            $hasAnySnapshotAmount = filled($feeAmount)
                || filled($feeAmountPerKg)
                || filled($feeAmountPerItem);

            if ((($feeName === '') || blank($feeType) || ! $hasAnySnapshotAmount) && ($additionalFeeId !== null)) {
                $additionalFee = AdditionalFee::query()->find($additionalFeeId);

                if ($additionalFee !== null) {
                    $feeName = $additionalFee->name;
                    $feeType = $additionalFee->fee_type;
                    $feeAmount = $additionalFee->amount;
                    $feeAmountPerKg = $additionalFee->amount_per_kg;
                    $feeAmountPerItem = $additionalFee->amount_per_item;
                }
            }

            if (($feeName === '') && ($additionalFeeId === null)) {
                continue;
            }

            $feeType = filled($feeType) ? (string) $feeType : AdditionalFee::TYPE_FIXED;
            $feeAmount = round((float) ($feeAmount ?? 0), 2);
            $feeAmountPerKg = round((float) ($feeAmountPerKg ?? 0), 2);
            $feeAmountPerItem = round((float) ($feeAmountPerItem ?? 0), 2);

            if (AdditionalFee::usesCombinedAmounts($feeType)) {
                $feeAmount = 0;
            } else {
                $feeAmountPerKg = 0;
                $feeAmountPerItem = 0;
            }

            $charge = AdditionalFee::calculateChargeForType(
                $feeType,
                $feeAmount,
                $weightKg,
                $itemQuantity,
                $feeAmountPerKg,
                $feeAmountPerItem,
            );

            $normalizedLines[] = [
                'additional_fee_id' => $additionalFeeId,
                'fee_name' => $feeName !== '' ? $feeName : 'Biaya tambahan',
                'fee_type' => $feeType,
                'fee_amount' => $feeAmount,
                'fee_amount_per_kg' => $feeAmountPerKg,
                'fee_amount_per_item' => $feeAmountPerItem,
                'calculation_basis' => $charge['basis'],
                'calculation_basis_kg' => $charge['weight_basis'],
                'calculation_basis_item' => $charge['item_basis'],
                'calculated_total' => $charge['total'],
                'is_legacy_snapshot' => filter_var($line['is_legacy_snapshot'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];

            if ($additionalFeeId !== null) {
                $selectedIds[] = $additionalFeeId;
            }
        }

        return $normalizedLines;
    }

    protected static function sumAdditionalFeeLines(array $lines): float
    {
        return round(
            collect($lines)->sum(fn (array $line): float => (float) ($line['calculated_total'] ?? 0)),
            2,
        );
    }

    protected static function getAdditionalFeeSelectOptions(int|string|null $selectedId = null, ?string $selectedName = null): array
    {
        $options = AdditionalFee::query()
            ->active()
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        $selectedId = filled($selectedId) ? (int) $selectedId : null;

        if (($selectedId !== null) && (! array_key_exists($selectedId, $options)) && filled($selectedName)) {
            $options[$selectedId] = $selectedName;
        }

        return $options;
    }

    protected static function hydrateAdditionalFeeLine(Get $get, Set $set, mixed $state): void
    {
        if (blank($state)) {
            $set('fee_name', null);
            $set('fee_type', null);
            $set('fee_amount', 0);
            $set('fee_amount_per_kg', 0);
            $set('fee_amount_per_item', 0);
            $set('is_legacy_snapshot', false);

            static::recalculateTotalsFromNestedAdditionalFeeLine($get, $set);

            return;
        }

        $additionalFee = AdditionalFee::query()->find($state);

        if ($additionalFee !== null) {
            $set('fee_name', $additionalFee->name);
            $set('fee_type', $additionalFee->fee_type);
            $set('fee_amount', (float) $additionalFee->amount);
            $set('fee_amount_per_kg', (float) $additionalFee->amount_per_kg);
            $set('fee_amount_per_item', (float) $additionalFee->amount_per_item);
            $set('is_legacy_snapshot', false);
        }

        static::recalculateTotalsFromNestedAdditionalFeeLine($get, $set);
    }

    protected static function recalculateTotalsFromNestedAdditionalFeeLine(Get $get, Set $set): void
    {
        $totals = static::calculateTotalsValues([
            'service_id' => $get('../../service_id'),
            'promo_id' => $get('../../promo_id'),
            'weight_kg' => $get('../../weight_kg'),
            'item_quantity' => $get('../../item_quantity'),
            'additional_fee_total' => $get('../../additional_fee_total'),
            'additional_fee_lines' => $get('../../additional_fee_lines'),
        ]);

        $set('../../additional_fee_total', $totals['additional_fee_total']);
        $set('../../subtotal', $totals['subtotal']);
        $set('../../discount_amount', $totals['discount_amount']);
        $set('../../total_amount', $totals['total_amount']);
    }

    protected static function buildAdditionalFeeCalculationPreview(Get $get): string
    {
        $feeType = (string) ($get('fee_type') ?: AdditionalFee::TYPE_FIXED);
        $feeAmount = round((float) ($get('fee_amount') ?? 0), 2);
        $feeAmountPerKg = round((float) ($get('fee_amount_per_kg') ?? 0), 2);
        $feeAmountPerItem = round((float) ($get('fee_amount_per_item') ?? 0), 2);
        $weightKg = max((float) ($get('../../weight_kg') ?? 0), 0);
        $itemQuantity = max((int) ($get('../../item_quantity') ?? 0), 0);
        $charge = AdditionalFee::calculateChargeForType(
            $feeType,
            $feeAmount,
            $weightKg,
            $itemQuantity,
            $feeAmountPerKg,
            $feeAmountPerItem,
        );

        return match ($feeType) {
            AdditionalFee::TYPE_PER_KG_AND_ITEM => sprintf(
                '%s x %s kg + %s x %s item = %s',
                static::formatCurrency($feeAmountPerKg),
                static::formatBasis($charge['weight_basis']),
                static::formatCurrency($feeAmountPerItem),
                static::formatBasis($charge['item_basis']),
                static::formatCurrency($charge['total']),
            ),
            AdditionalFee::TYPE_PER_KG => sprintf(
                '%s x %s kg = %s',
                static::formatCurrency($feeAmount),
                static::formatBasis($charge['basis']),
                static::formatCurrency($charge['total']),
            ),
            AdditionalFee::TYPE_PER_ITEM => sprintf(
                '%s x %s item = %s',
                static::formatCurrency($feeAmount),
                static::formatBasis($charge['basis']),
                static::formatCurrency($charge['total']),
            ),
            default => sprintf('%s tetap', static::formatCurrency($charge['total'])),
        };
    }

    protected static function resolvePromoHelperText(Get $get): string
    {
        $promoId = $get('promo_id');

        if (blank($promoId)) {
            return 'Promo aktif dan syarat minimal berat/item dicek otomatis saat total dihitung.';
        }

        $promo = Promo::query()->find($promoId);

        if ($promo === null) {
            return 'Promo tidak ditemukan. Silakan pilih promo lain yang masih aktif.';
        }

        if (! $promo->isCurrent()) {
            return 'Promo ini sudah tidak aktif untuk order baru, tapi tetap dipertahankan di order ini sebagai data lama.';
        }

        $weightKg = max((float) ($get('weight_kg') ?? 0), 0);
        $itemQuantity = max((int) ($get('item_quantity') ?? 0), 0);

        $missingRequirements = [];

        if (! $promo->meetsMinimumWeight($weightKg)) {
            $missingRequirements[] = sprintf(
                'berat cucian minimal %s kg, sedangkan sekarang %s kg',
                static::formatBasis($promo->min_order_weight ?? 0),
                static::formatBasis($weightKg),
            );
        }

        if (! $promo->meetsMinimumItems($itemQuantity)) {
            $missingRequirements[] = sprintf(
                'jumlah item minimal %s, sedangkan sekarang %s',
                static::formatBasis($promo->min_order_items ?? 0),
                static::formatBasis($itemQuantity),
            );
        }

        if ($missingRequirements !== []) {
            return 'Promo aktif, tapi baru berlaku jika '.implode(' dan ', $missingRequirements).'.';
        }

        return sprintf(
            'Promo aktif. Diskon %s%% akan dipakai karena semua syarat promo sudah terpenuhi (%s).',
            (int) $promo->discount_percent,
            $promo->getRequirementSummary(),
        );
    }

    protected static function formatCurrency(float|int|string $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }

    protected static function formatNumericInput(float|int|string|null $amount): string
    {
        return (string) (int) round((float) ($amount ?? 0));
    }

    protected static function formatBasis(float|int|string $basis): string
    {
        $basis = round((float) $basis, 2);

        if (fmod($basis, 1.0) === 0.0) {
            return number_format($basis, 0, ',', '.');
        }

        return rtrim(rtrim(number_format($basis, 2, ',', '.'), '0'), ',');
    }

    protected static function resolveWhatsAppUrl(Order $record): ?string
    {
        $phone = app(OrderQueueService::class)->normalizePhone((string) $record->customer_phone);

        if ($phone === '' || ! WhatsAppInbox::canAccess()) {
            return null;
        }

        return WhatsAppInbox::getUrl(['phone' => $phone]);
    }

    protected static function getOrderStatusOptions(bool $includePendingVerification = false): array
    {
        $options = [
            'pending' => 'Pending',
            'picked_up' => 'Sudah Diterima',
            'washing' => 'Sedang Dicuci',
            'drying' => 'Sedang Dikeringkan',
            'ironing' => 'Sedang Disetrika',
            'ready' => 'Siap Diambil',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
        ];

        if (! $includePendingVerification) {
            return $options;
        }

        return [
            'pending_verification' => 'Menunggu Validasi',
            ...$options,
        ];
    }

    protected static function getTableStatusOptions(Order $record): array
    {
        $options = static::getOrderStatusOptions(includePendingVerification: true);

        if (array_key_exists($record->status, $options)) {
            return $options;
        }

        return [
            $record->status => app(OrderQueueService::class)->getStatusLabel($record->status),
            ...$options,
        ];
    }
}
