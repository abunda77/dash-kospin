<?php

namespace App\Filament\Resources\RekeningKelompokResource\RelationManagers;

use App\Models\TransaksiRekeningKelompok;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class TransaksiRelationManager extends RelationManager
{
    protected static string $relationship = 'transaksi';

    protected static ?string $title = 'Mutasi Rekening Kelompok';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('tanggal_transaksi')
            ->defaultSort('tanggal_transaksi')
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
                    ->color(fn (TransaksiRekeningKelompok $record) => $record->id_profile === null ? 'gray' : 'primary'),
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
}
