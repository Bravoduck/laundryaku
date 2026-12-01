<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OutletSettingResource\Pages;
use App\Models\OutletSetting;
use App\Services\OutletOperatingHours;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;

class OutletSettingResource extends Resource
{
    protected static ?string $model = OutletSetting::class;

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasStaffPermission('outlet.view') ?? false;
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return auth()->user()?->hasStaffPermission('outlet.manage') ?? false;
    }


    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationLabel = 'Pengaturan Outlet';

    protected static ?string $modelLabel = 'Pengaturan Outlet';

    protected static ?string $pluralLabel = 'Pengaturan Outlet';

    protected static ?string $navigationGroup = 'Master Laundry';

    protected static ?int $navigationSort = 10;

    public static function canCreate(): bool
    {
        return (auth()->user()?->hasStaffPermission('outlet.manage') ?? false) && ! OutletSetting::query()->exists();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identitas Outlet Laundry')
                    ->description('Informasi nama dan kontak resmi yang akan disampaikan chatbot kepada pelanggan.')
                    ->schema([
                        Forms\Components\TextInput::make('business_name')
                            ->label('Nama Laundry / Usaha')
                            ->required()
                            ->maxLength(255),

                        Forms\Components\TextInput::make('tagline')
                            ->label('Slogan / Tagline')
                            ->maxLength(255),

                        Forms\Components\TextInput::make('phone_number')
                            ->label('Nomor Telepon / WhatsApp CS')
                            ->tel()
                            ->required()
                            ->maxLength(50),
                    ])->columns(3),

                Forms\Components\Section::make('Lokasi & Area Jangkauan')
                    ->description('Alamat fisik dan patokan toko agar pelanggan mudah menemukan outlet.')
                    ->schema([
                        Forms\Components\Textarea::make('address')
                            ->label('Alamat Lengkap Outlet')
                            ->rows(3)
                            ->required()
                            ->columnSpan(['default' => 1, 'lg' => 2]),

                        Forms\Components\TextInput::make('benchmark_location')
                            ->label('Patokan Lokasi')
                            ->maxLength(255)
                            ->placeholder('Misal: Seberang SPBU, samping Indomaret')
                            ->columnSpan(1),

                        Forms\Components\TextInput::make('pickup_radius_km')
                            ->label('Radius Jemput Antar (Km)')
                            ->helperText('Untuk perencanaan petugas. Ketersediaan dan biaya antar jemput perlu dikonfirmasi; bot tidak membuat order jemput.')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(1000)
                            ->required()
                            ->default(5)
                            ->suffix('Km')
                            ->columnSpan(1),
                    ])->columns(['default' => 1, 'sm' => 2, 'lg' => 3]),

                Forms\Components\Section::make('Jam Operasional')
                    ->description('Atur jam setiap hari dalam format 24 jam (HH:mm), misalnya 08:00 atau 20:30. Status otomatis mengikuti jadwal dan zona waktu '.config('app.timezone', 'Asia/Jakarta').'. Jam tutup harus lebih akhir dari jam buka pada hari yang sama.')
                    ->schema([
                        static::statusField(),
                        Forms\Components\Group::make()
                            ->statePath('weekly_hours')
                            ->schema(array_map(fn (string $day, string $label) => Forms\Components\Group::make()
                                ->statePath($day)
                                ->schema([
                                    Forms\Components\Placeholder::make('day_label')->label('Hari')->content($label),
                                    ...static::hoursFields(in_array($day, ['saturday', 'sunday'], true) ? '18:00' : '20:00'),
                                ])->columns(['default' => 2, 'sm' => 2, 'lg' => 4]), array_keys(OutletOperatingHours::DAYS), array_values(OutletOperatingHours::DAYS))),
                    ]),

                Forms\Components\Section::make('Jadwal Khusus & Hari Libur')
                    ->description('Opsional: tambahkan tanggal libur atau perubahan jam sementara. Jadwal khusus menggantikan jadwal mingguan hanya pada tanggal tersebut.')
                    ->schema([
                        Forms\Components\Repeater::make('special_hours')
                            ->label('Tanggal khusus')
                            ->defaultItems(0)
                            ->reorderable(false)
                            ->addActionLabel('Tambah tanggal khusus')
                            ->schema([
                                Forms\Components\DatePicker::make('date')
                                    ->label('Tanggal')->required()->distinct()->displayFormat('d/m/Y'),
                                ...static::hoursFields('20:00', true),
                            ])->columns(['default' => 1, 'sm' => 2, 'lg' => 4]),
                    ]),

                Forms\Components\Section::make('Metode Pembayaran & Rekening')
                    ->description('Seluruh pembayaran diproses di kasir. Detail rekening disimpan untuk petugas dan tidak ditampilkan chatbot.')
                    ->schema([
                        Forms\Components\Select::make('payment_methods')
                            ->label('Opsi Pembayaran yang Diterima')
                            ->multiple()
                            ->options(['Cash' => 'Tunai', 'QRIS' => 'QRIS di kasir', 'Transfer Bank' => 'Transfer di kasir'])
                            ->required()
                            ->default(['Cash', 'Transfer Bank', 'QRIS'])
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('bank_name')
                            ->label('Nama Bank')
                            ->maxLength(255)
                            ->default('BCA')
                            ->placeholder('BCA / Mandiri / BRI / BNI'),

                        Forms\Components\TextInput::make('bank_account_number')
                            ->label('Nomor Rekening')
                            ->maxLength(255)
                            ->placeholder('1234567890'),

                        Forms\Components\TextInput::make('bank_account_holder')
                            ->label('Atas Nama Rekening')
                            ->maxLength(255)
                            ->placeholder('Nama Pemilik Toko'),

                        Forms\Components\TextInput::make('qris_notes')
                            ->label('Keterangan QRIS')
                            ->maxLength(255)
                            ->default('Scan QRIS tersedia langsung di meja kasir outlet.')
                            ->columnSpanFull(),
                    ])->columns(3),
            ]);
    }

    private static function statusField(): Forms\Components\Select
    {
        return Forms\Components\Select::make('operational_status')
            ->label('Status Outlet')
            ->options(['open' => 'Buka — mengikuti jadwal', 'closed' => 'Libur / Tutup sementara'])
            ->default('open')->required()->in(['open', 'closed'])
            ->helperText('Libur / Tutup sementara berlaku setiap hari hingga diubah kembali ke Buka. Chatbot otomatis menyampaikan informasi libur.');
    }

    private static function hoursFields(string $defaultClose, bool $closed = false): array
    {
        // The custom picker keeps a date internally; only the 24-hour time is relevant here.
        $timeForValidation = static function (?string $state): ?string {
            return preg_match('/^\d{4}-\d{2}-\d{2}[ T](\d{2}:\d{2}):\d{2}$/D', $state ?? '', $matches)
                ? $matches[1]
                : $state;
        };

        return [
            Forms\Components\Toggle::make('is_closed')
                ->label('Libur / Tutup')->default($closed)->live(),
            Forms\Components\TimePicker::make('opens_at')
                ->label('Jam Buka')->seconds(false)->format('H:i')->default('08:00')
                ->mutateStateForValidationUsing($timeForValidation)
                ->required(fn (Forms\Get $get): bool => ! $get('is_closed'))
                ->disabled(fn (Forms\Get $get): bool => (bool) $get('is_closed'))->dehydrated()
                ->rules(['nullable', 'date_format:H:i']),
            Forms\Components\TimePicker::make('closes_at')
                ->label('Jam Tutup')->seconds(false)->format('H:i')->default($defaultClose)
                ->mutateStateForValidationUsing($timeForValidation)
                ->required(fn (Forms\Get $get): bool => ! $get('is_closed'))
                ->disabled(fn (Forms\Get $get): bool => (bool) $get('is_closed'))->dehydrated()
                ->rules([
                    'nullable', 'date_format:H:i',
                    fn (Forms\Get $get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get, $timeForValidation): void {
                        if (! $get('is_closed') && $value <= $timeForValidation($get('opens_at'))) {
                            $fail('Jam tutup harus lebih akhir dari jam buka pada hari yang sama.');
                        }
                    },
                ]),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOutletSettings::route('/'),
            'edit' => Pages\EditOutletSetting::route('/{record}/edit'),
        ];
    }
}
