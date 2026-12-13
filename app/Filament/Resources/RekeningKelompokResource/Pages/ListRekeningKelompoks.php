<?php

namespace App\Filament\Resources\RekeningKelompokResource\Pages;

use App\Filament\Resources\RekeningKelompokResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListRekeningKelompoks extends ListRecords
{
    protected static string $resource = RekeningKelompokResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
