<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ActivityResource\Pages\ManageActivities;
use Filament\Tables;
use Filament\Tables\Table;
use TomatoPHP\FilamentLogger\Filament\Resources\ActivityResource as BaseActivityResource;

/**
 * Menggantikan resource bawaan plugin filament-logger (yang didaftarkan lewat
 * FilamentLoggerPlugin) hanya untuk menambah tautan cek IP pada kolom
 * Remote address. Plugin-nya tetap dipakai untuk resource lain.
 */
class ActivityResource extends BaseActivityResource
{
    public static function table(Table $table): Table
    {
        $table = parent::table($table);

        $remoteAddress = $table->getColumn('remote_address');

        if ($remoteAddress instanceof Tables\Columns\TextColumn) {
            $remoteAddress->url(
                fn ($record): ?string => filled($record->remote_address)
                    ? 'https://check-host.net/ip-info?host='.urlencode((string) $record->remote_address)
                    : null,
                shouldOpenInNewTab: true,
            );
        }

        return $table;
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageActivities::route('/'),
        ];
    }
}
