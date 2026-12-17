<?php

namespace App\Filament\Resources\RekeningKelompokResource\RelationManagers;

use App\Models\AnggotaRekeningKelompok;
use App\Models\TransaksiRekeningKelompok;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Colors\Color;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TransaksiRelationManager extends RelationManager
{
    protected static string $relationship = 'transaksi';

    protected static ?string $title = 'Mutasi Rekening Kelompok';

    public function table(Table $table): Table
    {
        $warnaAnggota = $this->warnaAnggota();

        return $table
            ->recordTitleAttribute('tanggal_transaksi')
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('tanggal_transaksi')->orderByDesc('id'))
            ->columns([
                Tables\Columns\TextColumn::make('tanggal_transaksi')
                    ->label('Tanggal')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('profile')
                    ->label('Anggota')
                    ->getStateUsing(fn (TransaksiRekeningKelompok $record) => $record->id_profile === null
                        ? 'Kelompok'
                        : trim(($record->profile?->first_name ?? '').' '.($record->profile?->last_name ?? '')))
                    ->badge()
                    ->color(fn (TransaksiRekeningKelompok $record) => $record->id_profile === null
                        ? 'gray'
                        : ($warnaAnggota[(int) $record->id_profile] ?? 'primary')),
                Tables\Columns\TextColumn::make('keterangan')
                    ->label('Keterangan')
                    ->wrap()
                    ->searchable(),
                Tables\Columns\TextColumn::make('debit')
                    ->label('Debit')
                    ->getStateUsing(fn (TransaksiRekeningKelompok $record) => $record->jenis_transaksi === TransaksiRekeningKelompok::JENIS_SETORAN ? (float) $record->jumlah : null)
                    ->money('IDR', locale: 'id')
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('kredit')
                    ->label('Kredit')
                    ->getStateUsing(fn (TransaksiRekeningKelompok $record) => $record->jenis_transaksi === TransaksiRekeningKelompok::JENIS_PENARIKAN ? (float) $record->jumlah : null)
                    ->money('IDR', locale: 'id')
                    ->color('danger')
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('kode_transaksi')
                    ->label('Kode')
                    ->toggleable(isToggledHiddenByDefault: true),
            ]);
    }

    /**
     * Peta warna badge per anggota. Hue disebar dengan golden angle dari seed
     * id rekening, jadi tiap anggota dapat warna berbeda dan stabil di setiap render.
     *
     * @return array<int, array<string, string>>
     */
    private function warnaAnggota(): array
    {
        $idProfiles = AnggotaRekeningKelompok::query()
            ->where('rekening_kelompok_id', $this->getOwnerRecord()->getKey())
            ->orderBy('id')
            ->pluck('id_profile')
            ->map(fn ($idProfile) => (int) $idProfile)
            ->unique()
            ->values();

        $seedHue = crc32('rekening-kelompok-'.$this->getOwnerRecord()->getKey()) % 360;

        return $idProfiles
            ->mapWithKeys(fn (int $idProfile, int $index) => [
                $idProfile => Color::hex($this->hslKeHex(
                    fmod($seedHue + ($index * 137.508), 360.0),
                    0.62,
                    0.42,
                )),
            ])
            ->all();
    }

    private function hslKeHex(float $hue, float $saturation, float $lightness): string
    {
        $chroma = (1 - abs((2 * $lightness) - 1)) * $saturation;
        $second = $chroma * (1 - abs(fmod($hue / 60, 2) - 1));
        $match = $lightness - ($chroma / 2);

        [$red, $green, $blue] = match (true) {
            $hue < 60 => [$chroma, $second, 0],
            $hue < 120 => [$second, $chroma, 0],
            $hue < 180 => [0, $chroma, $second],
            $hue < 240 => [0, $second, $chroma],
            $hue < 300 => [$second, 0, $chroma],
            default => [$chroma, 0, $second],
        };

        return sprintf(
            '#%02x%02x%02x',
            (int) round(($red + $match) * 255),
            (int) round(($green + $match) * 255),
            (int) round(($blue + $match) * 255),
        );
    }
}
