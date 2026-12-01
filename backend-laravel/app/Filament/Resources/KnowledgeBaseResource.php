<?php

namespace App\Filament\Resources;

use App\Filament\Resources\KnowledgeBaseResource\Pages;
use App\Models\KnowledgeBase;
use App\Services\CustomerAnswerService;
use App\Support\KnowledgeBaseNominal;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Enums\RecordCheckboxPosition;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

class KnowledgeBaseResource extends Resource
{
    protected static ?string $model = KnowledgeBase::class;

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasStaffPermission('knowledge.view') ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->hasStaffPermission('knowledge.manage') ?? false;
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return auth()->user()?->hasStaffPermission('knowledge.manage') ?? false;
    }


    protected static ?string $navigationIcon = 'heroicon-o-book-open';

    protected static ?string $navigationLabel = 'Knowledge Base';

    protected static ?string $pluralLabel = 'Knowledge Base Chatbot';

    protected static ?string $navigationGroup = 'Chatbot';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        return auth()->user()?->hasStaffPermission('knowledge.view') ?? false;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('question')
                    ->label('Pertanyaan Contoh')
                    ->required()
                    ->maxLength(2000)
                    ->live(onBlur: true)
                    ->columnSpanFull(),

                Forms\Components\Select::make('category')
                    ->label('Kategori')
                    ->options([
                        'harga' => 'Harga',
                        'layanan' => 'Layanan',
                        'promo' => 'Promo',
                        'order' => 'Order',
                        'status' => 'Status Laundry',
                        'mesin' => 'Mesin & Operasional',
                        'lokasi' => 'Lokasi & Jam Operasional',
                        'pembayaran' => 'Pembayaran',
                        'keluhan' => 'Keluhan',
                        'perawatan' => 'Perawatan Khusus',
                        'lainnya' => 'Lainnya',
                    ])
                    ->required(),

                Forms\Components\Select::make('response_key')
                    ->label('Sumber jawaban')
                    ->placeholder('Teks FAQ — kebijakan tanpa nominal')
                    ->options(CustomerAnswerService::RESPONSE_OPTIONS)
                    ->live()
                    ->afterStateUpdated(function (Set $set, ?string $state, ?string $old): void {
                        if (KnowledgeBaseNominal::usesDatabase($state) || KnowledgeBaseNominal::usesDatabase($old)) {
                            $set('answer', '');
                        }
                    })
                    ->helperText('Pertanyaan tentang nominal: pilih Harga layanan aktif, Biaya tambahan aktif, atau Promo yang sedang berlaku.'),

                Forms\Components\Placeholder::make('database_answer')
                    ->label('Nominal otomatis dari database')
                    ->visible(fn (Get $get): bool => KnowledgeBaseNominal::usesDatabase($get('response_key')))
                    ->content(function (Get $get): HtmlString {
                        $source = $get('response_key');
                        if (! KnowledgeBaseNominal::usesDatabase($source)) {
                            return new HtmlString('');
                        }

                        return new HtmlString(view('filament.forms.knowledge-nominal-answer', [
                            'masterName' => KnowledgeBaseNominal::SOURCES[$source],
                            'masterUrl' => match ($source) {
                                'prices' => ServiceResource::getUrl(),
                                'fees' => AdditionalFeeResource::getUrl(),
                                'promos' => PromoResource::getUrl(),
                            },
                            'preview' => app(CustomerAnswerService::class)->resolve($source, (string) $get('question'), ''),
                        ])->render());
                    })
                    ->columnSpanFull(),

                Forms\Components\Textarea::make('answer')
                    ->label('Teks jawaban FAQ')
                    ->visible(fn (Get $get): bool => blank($get('response_key')))
                    ->dehydrated(fn (Get $get): bool => blank($get('response_key')))
                    ->required(fn (Get $get): bool => blank($get('response_key')))

                    ->maxLength(10000)
                    ->rules([
                        fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            if (blank($get('response_key')) && KnowledgeBaseNominal::containsAmount((string) $value)) {
                                $fail(KnowledgeBaseNominal::VALIDATION_MESSAGE);
                            }
                        },
                    ])
                    ->helperText('Tulis kebijakan outlet yang sudah Anda tinjau. Nominal harga, biaya, dan diskon harus memakai sumber data master. Teks FAQ lama perlu diperiksa sebelum dipublikasikan.')
                    ->rows(4)
                    ->columnSpanFull(),

                Forms\Components\TagsInput::make('keywords')
                    ->view('filament.forms.knowledge-tags-input')
                    ->label('Keywords')
                    ->separator(','),

                Forms\Components\TagsInput::make('aliases')
                    ->view('filament.forms.knowledge-tags-input')
                    ->label('Variasi pertanyaan pelanggan')
                    ->helperText('Gunakan variasi bahasa dengan maksud yang sama. Jangan gabungkan pertanyaan yang berbeda.')
                    ->columnSpanFull(),
                Forms\Components\TextInput::make('canonical_key')
                    ->label('ID FAQ')
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->helperText('FAQ dengan maksud berbeda perlu ID berbeda.'),
                Forms\Components\Select::make('publication_status')
                    ->label('Status FAQ')
                    ->options([
                        'draft' => 'Draf — belum digunakan chatbot',
                        'published' => 'Aktif — digunakan chatbot',
                        'inactive' => 'Nonaktif — disimpan, tidak digunakan chatbot',
                    ])
                    ->required()
                    ->selectablePlaceholder(false)
                    ->default('draft')
                    ->dehydrated(false)
                    ->live()
                    ->afterStateHydrated(fn (Forms\Components\Select $component, ?KnowledgeBase $record) => $component->state($record ? static::publicationState($record) : 'draft'))
                    ->afterStateUpdated(function (Set $set, string $state): void {
                        $set('needs_review', $state === 'draft');
                        $set('is_public', $state === 'published');
                        $set('is_active', $state !== 'inactive');
                    })
                    ->helperText('Pilih Aktif setelah jawaban sesuai kebijakan outlet, lalu simpan. Gunakan Draf saat masih disusun atau Nonaktif untuk menghentikan penggunaannya tanpa menghapus FAQ.')
                    ->columnSpanFull(),
                Forms\Components\Hidden::make('is_public')->default(false),
                Forms\Components\Hidden::make('needs_review')->default(true),
                Forms\Components\Hidden::make('is_active')->default(true),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(fn (KnowledgeBase $record): string => static::getUrl('edit', ['record' => $record]))
            ->recordCheckboxPosition(RecordCheckboxPosition::BeforeCells)
            ->deselectAllRecordsWhenFiltered()
            ->columns([
                Tables\Columns\TextColumn::make('mobile_question')
                    ->label('FAQ dan sumber jawaban')
                    ->getStateUsing(fn (KnowledgeBase $record): string => (string) $record->question)
                    ->description(fn (KnowledgeBase $record): string => static::sourceLabel($record).' · '.static::usageStatus($record))
                    ->weight(FontWeight::Medium)
                    ->wrap()
                    ->hiddenFrom('xl'),
                Tables\Columns\TextColumn::make('question')
                    ->label('Pertanyaan')
                    ->searchable()
                    ->weight(FontWeight::Medium)
                    ->wrap()
                    ->width('30%')
                    ->lineClamp(3)
                    ->tooltip(fn (KnowledgeBase $record): string => (string) $record->question)
                    ->visibleFrom('xl'),
                Tables\Columns\TextColumn::make('category')
                    ->label('Kategori')
                    ->badge()
                    ->width('7rem')
                    ->visibleFrom('xl'),
                Tables\Columns\TextColumn::make('answer')
                    ->label('Jawaban / pengambilan data')
                    ->getStateUsing(fn (KnowledgeBase $record): string => match (true) {
                        ! blank($record->response_key) => 'Jawaban dinamis dari: ' . (CustomerAnswerService::RESPONSE_OPTIONS[$record->response_key] ?? $record->response_key),
                        (bool) $record->needs_review => 'Draf belum ditinjau. Buka FAQ untuk memeriksa isi sebelum publikasi.',
                        default => (string) $record->answer,
                    })
                    ->wrap()
                    ->wrapHeader()
                    ->limit(160)
                    ->lineClamp(3)
                    ->visibleFrom('xl'),
                Tables\Columns\TextColumn::make('response_key')->label('Sumber jawaban')
                    ->getStateUsing(fn (KnowledgeBase $record): string => static::sourceLabel($record))
                    ->description(fn (KnowledgeBase $record): ?string => KnowledgeBaseNominal::usesDatabase($record->response_key) ? 'Data master terbaru' : null)
                    ->wrap()
                    ->wrapHeader()
                    ->width('10rem')
                    ->visibleFrom('xl'),
                Tables\Columns\TextColumn::make('usage_status')
                    ->label('Status')
                    ->getStateUsing(fn (KnowledgeBase $record): string => static::usageStatus($record))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Aktif' => 'success', 'Draf' => 'warning', default => 'gray',
                    })
                    ->width('6.5rem')
                    ->visibleFrom('xl'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('publication_status')
                    ->label('Status FAQ')
                    ->placeholder('Semua status')
                    ->options(['published' => 'Aktif', 'draft' => 'Draf', 'inactive' => 'Nonaktif'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'published' => $query->customerVisible(),
                        'draft' => $query->where('needs_review', true),
                        'inactive' => $query->where('needs_review', false)
                            ->where(fn (Builder $query): Builder => $query->where('is_public', false)->orWhere('is_active', false)),
                        default => $query,
                    }),
                Tables\Filters\SelectFilter::make('response_key')->label('Sumber jawaban')
                    ->options(CustomerAnswerService::RESPONSE_OPTIONS),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(2)
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->label('Hapus terpilih')
                        ->authorize(fn (): bool => static::canDeleteAny())
                        ->databaseTransaction()
                        ->modalHeading(fn (Collection $records): string => 'Hapus '.$records->count().' FAQ terpilih?')
                        ->modalDescription('FAQ yang dipilih akan dihapus permanen dan tidak lagi digunakan chatbot. Tindakan ini tidak dapat dibatalkan. Periksa jumlah pilihan sebelum melanjutkan.')
                        ->modalSubmitActionLabel('Ya, hapus FAQ')
                        ->modalCancelActionLabel('Batal')
                        ->successNotificationTitle(fn (Collection $records): string => $records->count().' FAQ berhasil dihapus')
                        ->after(fn (Pages\ListKnowledgeBases $livewire) => $livewire->resetPage()),
                ])->label('Tindakan')->labeledFrom(null)->button(),
            ]);
    }

    public static function sourceLabel(KnowledgeBase $record): string
    {
        return filled($record->response_key)
            ? (CustomerAnswerService::RESPONSE_OPTIONS[$record->response_key] ?? 'Sumber tidak dikenal')
            : 'Teks FAQ';
    }

    public static function usageStatus(KnowledgeBase $record): string
    {
        return match (static::publicationState($record)) {
            'draft' => 'Draf',
            'inactive' => 'Nonaktif',
            default => 'Aktif',
        };
    }

    public static function publicationState(KnowledgeBase $record): string
    {
        return match (true) {
            (bool) $record->needs_review => 'draft',
            ! $record->is_active || ! $record->is_public => 'inactive',
            default => 'published',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListKnowledgeBases::route('/'),
            'create' => Pages\CreateKnowledgeBase::route('/create'),
            'edit' => Pages\EditKnowledgeBase::route('/{record}/edit'),
        ];
    }
}
