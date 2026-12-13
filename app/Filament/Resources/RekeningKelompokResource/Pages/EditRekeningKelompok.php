<?php

namespace App\Filament\Resources\RekeningKelompokResource\Pages;

use App\Filament\Resources\RekeningKelompokResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditRekeningKelompok extends EditRecord
{
    protected static string $resource = RekeningKelompokResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
