<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\StaffManagementService;
use App\Support\StaffPermissions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class StaffAccess extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';
    protected static ?string $navigationLabel = 'Manajemen Staff';
    protected static ?string $navigationGroup = 'Master Laundry';
    protected static ?int $navigationSort = 6;
    protected static ?string $title = 'Manajemen Staff';
    protected static string $view = 'filament.pages.staff-access';

    public static function canAccess(): bool
    {
        return auth()->user()?->isOwner() ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function getSubheading(): ?string
    {
        return 'Kelola profil, akun, dan kewenangan tim outlet dalam satu tempat.';
    }

    private function profileForm(bool $create = false): array
    {
        return [
            Forms\Components\Section::make('Profil staff')->columns(2)->schema([
                Forms\Components\TextInput::make('name')->label('Nama lengkap')->required()->maxLength(255),
                Forms\Components\TextInput::make('phone')->label('Nomor telepon')->tel()->maxLength(30)->placeholder('0812 3456 7890'),
                Forms\Components\TextInput::make('position')->label('Jabatan / tugas')->maxLength(100)->placeholder('Contoh: Front desk'),
                Forms\Components\DatePicker::make('joined_at')->label('Tanggal bergabung')->native(false),
                Forms\Components\Textarea::make('address')->label('Alamat')->maxLength(2000)->rows(2)->columnSpanFull(),
                Forms\Components\Textarea::make('staff_notes')->label('Catatan internal')->maxLength(2000)->rows(2)->columnSpanFull(),
            ]),
            Forms\Components\Section::make('Akun login')->columns(2)->schema([
                Forms\Components\TextInput::make('email')->label('Email login')->email()->required()->maxLength(255),
                Forms\Components\TextInput::make('password')->label($create ? 'Kata sandi' : 'Kata sandi baru')->password()->revealable()->required($create)->minLength(10)->maxLength(255)
                    ->helperText($create ? 'Minimal 10 karakter.' : 'Kosongkan jika kata sandi tetap sama.'),
                Forms\Components\Toggle::make('is_active')->label('Akun aktif')->default(true)->helperText('Akun nonaktif langsung kehilangan akses ke panel.')->columnSpanFull(),
            ]),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('create_staff')->label('Tambah staff')->icon('heroicon-o-plus')->authorize(fn () => static::canAccess())
            ->modalHeading('Tambah staff')->modalWidth('2xl')->form($this->profileForm(true))->modalSubmitActionLabel('Tambah staff')
            ->action(function (array $data): void {
                app(StaffManagementService::class)->save(auth()->user(), $data);
                Notification::make()->success()->title('Staff berhasil ditambahkan')->body('Atur akses sesuai tugasnya melalui tombol Atur akses.')->send();
            })];
    }

    private function permissionForm(): array
    {
        $sections = [];
        foreach (StaffPermissions::groups() as $group => $definitions) {
            $toggles = [];
            foreach ($definitions as $key => $definition) {
                $toggles[] = Forms\Components\Toggle::make($key === 'orders.payments' ? 'can_record_payments' : 'permissions.'.str_replace('.', '_', $key))
                    ->label($definition[0])->helperText($definition[1]);
            }
            $sections[] = Forms\Components\Section::make($group)->columns(2)->schema($toggles);
        }
        $sections[] = Forms\Components\Textarea::make('reason')->label('Alasan perubahan akses')->required()->maxLength(2000)->rows(2);
        return $sections;
    }

    public function table(Table $table): Table
    {
        return $table->query(User::query()->where('role', User::ROLE_STAFF))->columns([
            Tables\Columns\TextColumn::make('name')->label('Staff')->description(fn (User $record) => $record->position ?: 'Staff outlet')->searchable()->sortable(),
            Tables\Columns\TextColumn::make('phone')->label('Telepon')->searchable()->placeholder('Belum diisi'),
            Tables\Columns\TextColumn::make('email')->label('Email login')->searchable()->toggleable(),
            Tables\Columns\TextColumn::make('is_active')->label('Akun')->badge()->formatStateUsing(fn (bool $state) => $state ? 'Aktif' : 'Nonaktif')->color(fn (bool $state) => $state ? 'success' : 'gray'),
            Tables\Columns\TextColumn::make('can_record_payments')->label('Kasir')->badge()->formatStateUsing(fn (bool $state) => $state ? 'Diizinkan' : 'Tidak diizinkan')->color(fn (bool $state) => $state ? 'success' : 'gray'),
            Tables\Columns\TextColumn::make('joined_at')->label('Bergabung')->date('d M Y')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
        ])->filters([Tables\Filters\TernaryFilter::make('is_active')->label('Status akun')->trueLabel('Aktif')->falseLabel('Nonaktif')])
            ->actions([
                Tables\Actions\Action::make('view_profile')->label('Profil')->icon('heroicon-o-identification')->authorize(fn () => static::canAccess())
                    ->modalHeading(fn (User $record) => 'Profil '.$record->name)->modalWidth('2xl')->form($this->profileForm())->disabledForm()
                    ->fillForm(fn (User $record) => $record->only(['name', 'phone', 'position', 'joined_at', 'address', 'staff_notes', 'email', 'is_active']))->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                Tables\Actions\Action::make('edit_staff')->label('Edit')->icon('heroicon-o-pencil-square')->authorize(fn () => static::canAccess())
                    ->modalHeading('Edit profil staff')->modalWidth('2xl')->form($this->profileForm())->modalSubmitActionLabel('Simpan profil')
                    ->fillForm(fn (User $record) => $record->only(['name', 'phone', 'position', 'joined_at', 'address', 'staff_notes', 'email', 'is_active']))
                    ->action(function (User $record, array $data): void {
                        app(StaffManagementService::class)->save(auth()->user(), $data, $record);
                        Notification::make()->success()->title('Profil staff disimpan')->send();
                    }),
                Tables\Actions\Action::make('configure_cashier')->label('Atur akses')->icon('heroicon-o-key')->authorize(fn () => static::canAccess())
                    ->modalHeading(fn (User $record) => 'Akses '.$record->name)->modalWidth('3xl')
                    ->modalDescription('Aktifkan sesuai tugas staff. Menonaktifkan akses lihat juga menonaktifkan tindakan pada bagian tersebut. Pengelolaan staff, penghapusan order, dan koreksi pembayaran tetap menjadi kewenangan owner.')
                    ->fillForm(function (User $record): array {
                        $permissions = array_replace(StaffPermissions::defaults(), ['orders.payments' => $record->can_record_payments], $record->staff_permissions ?? []);
                        $values = [];
                        foreach ($permissions as $key => $value) {
                            $values[str_replace('.', '_', $key)] = $value;
                        }
                        return ['permissions' => $values, 'can_record_payments' => $permissions['orders.payments']];
                    })->form($this->permissionForm())->modalSubmitActionLabel('Simpan akses')
                    ->action(function (User $record, array $data): void {
                        $permissions = [];
                        foreach (StaffPermissions::defaults() as $key => $default) {
                            $permissions[$key] = $key === 'orders.payments' ? ($data['can_record_payments'] ?? false) : ($data['permissions'][str_replace('.', '_', $key)] ?? false);
                        }
                        app(StaffManagementService::class)->permissions(auth()->user(), $record, $permissions, $data['reason']);
                        Notification::make()->success()->title('Akses staff diperbarui')->send();
                    }),
                Tables\Actions\Action::make('history')->label('Riwayat')->icon('heroicon-o-clock')->authorize(fn () => static::canAccess())
                    ->modalHeading('Riwayat perubahan staff')->modalContent(fn (User $record) => view('filament.pages.staff-history', [
                        'audits' => DB::table('staff_permission_audits')->leftJoin('users as actors', 'actors.id', '=', 'staff_permission_audits.changed_by')
                            ->where('user_id', $record->id)->select('staff_permission_audits.*', 'actors.name as actor_name')->orderByDesc('staff_permission_audits.id')->limit(50)->get(),
                    ]))->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                Tables\Actions\Action::make('delete_staff')->label('Hapus')->icon('heroicon-o-trash')->color('danger')->authorize(fn () => static::canAccess())
                    ->requiresConfirmation()->modalHeading('Hapus akun staff?')->modalDescription('Staff akan kehilangan akses login. Riwayat pesan, transaksi, dan perubahan akses tetap tersimpan untuk pemeriksaan owner.')
                    ->form([Forms\Components\Textarea::make('reason')->label('Alasan penghapusan')->required()->maxLength(2000)->rows(2)])
                    ->action(function (User $record, array $data): void {
                        app(StaffManagementService::class)->delete(auth()->user(), $record, $data['reason']);
                        Notification::make()->success()->title('Staff dihapus')->send();
                    }),
            ])->defaultSort('name')->bulkActions([])->emptyStateHeading('Belum ada staff')->emptyStateDescription('Tambahkan staff pertama, lalu tentukan akses sesuai tugasnya.');
    }
}
