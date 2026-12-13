<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RekeningKelompokResource\Pages;
use App\Filament\Resources\RekeningKelompokResource\RelationManagers\TransaksiRelationManager;
use App\Models\AnggotaRekeningKelompok;
use App\Models\Profile;
use App\Models\RekeningKelompok;
use App\Services\PorsiRekeningKelompokService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\RawJs;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class RekeningKelompokResource extends Resource
{
    protected static ?string $model = RekeningKelompok::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'Rekening Kelompok';

    protected static ?string $title = 'Rekening Kelompok';

    protected static ?string $modelLabel = 'Rekening Kelompok';

    protected static ?string $pluralModelLabel = 'Rekening Kelompok';

    public static function getNavigationGroup(): ?string
    {
        return 'Tabungan';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Informasi Kontrak')
                ->description('Tabungan berjangka kelompok. Setoran dicatat ole teller, dana baru dicairkan saat jatuh tempo.')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('no_rekening')
                        ->label('No Rekening')
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true)
                        ->default(fn () => self::nomorRekeningBaru())
                        ->helperText('Format: 4444-XXXX (dibuat otomatis)'),
                    Forms\Components\TextInput::make('nama_kelompok')
                        ->label('Nama Kelompok')
                        ->required()
                        ->maxLength(255),
                    Forms\Components\Select::make('id_profile_ketua')
                        ->label('Ketua / Penanggung Jawab')
                        ->relationship('ketua', 'first_name')
                        ->getOptionLabelFromRecordUsing(fn (Profile $record) => "{$record->first_name} {$record->last_name}")
                        ->searchable(['first_name', 'last_name'])
                        ->preload()
                        ->required(),
                    Forms\Components\Select::make('produk_tabungan')
                        ->label('Produk Tabungan')
                        ->relationship('produkTabungan', 'nama_produk')
                        ->searchable()
                        ->preload()
                        ->required()
                        ->helperText('Rate bunga mengikuti produk ini.'),
                    Forms\Components\Select::make('tenor_bulan')
                        ->label('Tenor (bulan)')
                        ->options(array_combine(range(1, 60), array_map(fn ($n) => "{$n} bulan", range(1, 60))))
                        ->default(12)
                        ->required()
                        ->live(),
                    Forms\Components\DatePicker::make('tanggal_mulai')
                        ->label('Tanggal Mulai')
                        ->default(now())
                        ->required()
                        ->live(),
                    Forms\Components\DatePicker::make('tanggal_jatuh_tempo')
                        ->label('Tanggal Jatuh Tempo')
                        ->required()
                        ->default(fn (Forms\Get $get) => $get('tanggal_mulai')
                            ? Carbon::parse($get('tanggal_mulai'))->addMonths((int) ($get('tenor_bulan') ?: 12))
                            : now()->addMonths((int) ($get('tenor_bulan') ?: 12)))
                        ->helperText('Otomatis dari tanggal mulai + tenor. Boleh disesuaikan.'),
                    Forms\Components\Select::make('status')
                        ->label('Status')
                        ->options([
                            'draft' => 'Draft',
                            'aktif' => 'Aktif',
                            'jatuh_tempo' => 'Jatuh Tempo',
                            'selesai' => 'Selesai',
                        ])
                        ->default('aktif')
                        ->required(),
                    Forms\Components\Textarea::make('notes')
                        ->label('Catatan')
                        ->rows(2)
                        ->columnSpanFull(),
                ])->columnSpanFull(),

            Forms\Components\Section::make('Anggota')
                ->description('Target setoran bulanan boleh berbeda untuk tiap anggota sesuai kesepakatan.')
                ->schema([
                    Forms\Components\Repeater::make('anggota')
                        ->relationship()
                        ->columns(5)
                        ->defaultItems(0)
                        ->addActionLabel('Tambah Anggota')
                        ->schema([
                            Forms\Components\Select::make('id_profile')
                                ->label('Anggota')
                                ->relationship('profile', 'first_name')
                                ->getOptionLabelFromRecordUsing(fn (Profile $record) => "{$record->first_name} {$record->last_name}")
                                ->searchable(['first_name', 'last_name'])
                                ->preload()
                                ->required(),
                            Forms\Components\Select::make('peran')
                                ->label('Peran')
                                ->options([
                                    'ketua' => 'Ketua',
                                    'anggota' => 'Anggota',
                                ])
                                ->default('anggota')
                                ->required(),
                            Forms\Components\TextInput::make('target_setoran_bulanan')
                                ->label('Target / bulan')
                                ->mask(RawJs::make('$money($input)'))
                                ->stripCharacters(',')
                                ->numeric()
                                ->prefix('Rp')
                                ->placeholder('200,000')
                                ->afterStateHydrated(function (Forms\Components\TextInput $component, $state) {
                                    if ($state) {
                                        $component->state(number_format($state, 0, '.', ','));
                                    }
                                })
                                ->dehydrateStateUsing(fn ($state) => (int) str_replace(',', '', (string) $state))
                                ->required(),
                            Forms\Components\DatePicker::make('tanggal_gabung')
                                ->label('Tgl Gabung')
                                ->default(now())
                                ->required(),
                            Forms\Components\Select::make('status')
                                ->label('Status')
                                ->options([
                                    'aktif' => 'Aktif',
                                    'keluar' => 'Keluar',
                                ])
                                ->default('aktif')
                                ->required(),
                        ]),
                ])->columnSpanFull(),
        ]);
    }

    public static function nomorRekeningBaru(): string
    {
        do {
            $number = '4444-'.str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        } while (RekeningKelompok::query()->where('no_rekening', $number)->exists());

        return $number;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('no_rekening')
                    ->label('No Rekening')
                    ->searchable()
                    ->copyable()
                    ->weight('bold')
                    ->color('primary'),
                Tables\Columns\TextColumn::make('nama_kelompok')
                    ->label('Kelompok')
                    ->searchable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('ketua')
                    ->label('Ketua')
                    ->getStateUsing(fn (RekeningKelompok $record) => trim(($record->ketua?->first_name ?? '').' '.($record->ketua?->last_name ?? '')))
                    ->searchable(['first_name', 'last_name']),
                Tables\Columns\TextColumn::make('anggota_count')
                    ->label('Anggota')
                    ->counts('anggota')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('tenor_bulan')
                    ->label('Tenor')
                    ->suffix(' bln')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('tanggal_jatuh_tempo')
                    ->label('Jatuh Tempo')
                    ->date('d M Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('saldo')
                    ->label('Saldo Kelompok')
                    ->getStateUsing(fn (RekeningKelompok $record) => $record->saldo)
                    ->money('IDR', locale: 'id')
                    ->weight('bold')
                    ->color('success')
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'aktif' => 'success',
                        'draft' => 'gray',
                        'jatuh_tempo' => 'warning',
                        'selesai' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->defaultSort('tanggal_jatuh_tempo')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft' => 'Draft',
                        'aktif' => 'Aktif',
                        'jatuh_tempo' => 'Jatuh Tempo',
                        'selesai' => 'Selesai',
                    ]),
            ])
            ->actions([
                Tables\Actions\Action::make('catatSetoran')
                    ->label('Catat Setoran')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->visible(fn (RekeningKelompok $record) => $record->status === 'aktif')
                    ->form(fn (RekeningKelompok $record) => [
                        Forms\Components\Select::make('id_profile')
                            ->label('Anggota Penyetor')
                            ->options(
                                AnggotaRekeningKelompok::query()
                                    ->with('profile')
                                    ->where('rekening_kelompok_id', $record->getKey())
                                    ->where('status', 'aktif')
                                    ->get()
                                    ->mapWithKeys(fn (AnggotaRekeningKelompok $row) => [$row->id_profile => $row->nama_lengkap])
                            )
                            ->required(),
                        Forms\Components\TextInput::make('jumlah')
                            ->label('Nominal')
                            ->mask(RawJs::make('$money($input)'))
                            ->stripCharacters(',')
                            ->numeric()
                            ->prefix('Rp')
                            ->required()
                            ->dehydrateStateUsing(fn ($state) => (int) str_replace(',', '', (string) $state)),
                        Forms\Components\Textarea::make('keterangan')
                            ->label('Keterangan')
                            ->rows(2)
                            ->default('Setoran kelompok'),
                    ])
                    ->action(function (RekeningKelompok $record, array $data) {
                        try {
                            app(PorsiRekeningKelompokService::class)->catatSetoran(
                                $record,
                                (int) $data['id_profile'],
                                (float) $data['jumlah'],
                                $data['keterangan'] ?? 'Setoran kelompok',
                                'ST',
                                (string) (Auth::guard('admin')->id() ?? '')
                            );

                            Notification::make()->title('Setoran tercatat')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal mencatat setoran')->body($e->getMessage())->danger()->send();
                        }
                    }),

                Tables\Actions\Action::make('cairkan')
                    ->label('Cairkan')
                    ->icon('heroicon-o-check-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Cairkan Rekening Kelompok')
                    ->modalDescription('Seluruh saldo kelompok akan dicairkan dan kontrak ditutup. Tindakan ini tidak bisa dibatalkan.')
                    ->visible(fn (RekeningKelompok $record) => in_array($record->status, ['aktif', 'jatuh_tempo'], true))
                    ->action(function (RekeningKelompok $record) {
                        try {
                            app(PorsiRekeningKelompokService::class)->cairkan(
                                $record,
                                (string) (Auth::guard('admin')->id() ?? '')
                            );

                            Notification::make()->title('Rekening kelompok dicairkan')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal mencairkan')->body($e->getMessage())->danger()->send();
                        }
                    }),

                Tables\Actions\Action::make('cetakFormulirPembukaan')
                    ->label('Formulir Pembukaan')
                    ->icon('heroicon-o-document-plus')
                    ->color('gray')
                    ->action(function (RekeningKelompok $record) {
                        $pdf = Pdf::loadView('pdf.formulir-pembukaan-rekening-kelompok', [
                            'rekening' => $record,
                            'anggota' => $record->anggota->sortByDesc(fn (AnggotaRekeningKelompok $row) => $row->peran === 'ketua'),
                        ]);

                        return response()->streamDownload(
                            fn () => print $pdf->output(),
                            'formulir-pembukaan-'.$record->no_rekening.'.pdf'
                        );
                    }),

                Tables\Actions\Action::make('cetakBukuTabungan')
                    ->label('Buku Tabungan')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->action(function (RekeningKelompok $record) {
                        $pdf = Pdf::loadView('pdf.buku-tabungan-kelompok', [
                            'rekening' => $record,
                            'transaksi' => $record->transaksi()->orderBy('tanggal_transaksi')->orderBy('id')->get(),
                            'semuaPorsi' => app(PorsiRekeningKelompokService::class)->hitung($record),
                        ]);

                        return response()->streamDownload(
                            fn () => print $pdf->output(),
                            'buku-tabungan-'.$record->no_rekening.'.pdf'
                        );
                    }),

                Tables\Actions\Action::make('cetakRekeningKoran')
                    ->label('Rekening Koran')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->form(fn (RekeningKelompok $record) => [
                        Forms\Components\Select::make('id_profile')
                            ->label('Anggota')
                            ->options(
                                AnggotaRekeningKelompok::query()
                                    ->with('profile')
                                    ->where('rekening_kelompok_id', $record->getKey())
                                    ->get()
                                    ->mapWithKeys(fn (AnggotaRekeningKelompok $row) => [$row->id_profile => $row->nama_lengkap])
                            )
                            ->required(),
                    ])
                    ->action(function (RekeningKelompok $record, array $data) {
                        $porsi = app(PorsiRekeningKelompokService::class)->hitung($record)
                            ->firstWhere('id_profile', (int) $data['id_profile']);

                        if (! $porsi) {
                            Notification::make()->title('Anggota tidak ditemukan pada rekening ini')->danger()->send();

                            return null;
                        }

                        $pdf = Pdf::loadView('pdf.rekening-koran-anggota-kelompok', [
                            'rekening' => $record,
                            'porsi' => $porsi,
                            'transaksi' => $record->transaksi()
                                ->where('id_profile', (int) $data['id_profile'])
                                ->orderBy('tanggal_transaksi')
                                ->orderBy('id')
                                ->get(),
                        ]);

                        return response()->streamDownload(
                            fn () => print $pdf->output(),
                            'rekening-koran-'.$record->no_rekening.'-'.$porsi['id_profile'].'.pdf'
                        );
                    }),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            TransaksiRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRekeningKelompoks::route('/'),
            'create' => Pages\CreateRekeningKelompok::route('/create'),
            'edit' => Pages\EditRekeningKelompok::route('/{record}/edit'),
        ];
    }
}
