<?php

namespace App\Filament\Resources\ActivityResource\Pages;

use App\Filament\Resources\ActivityResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use TomatoPHP\FilamentLogger\Models\Activity;

class ManageActivities extends ManageRecords
{
    protected static string $resource = ActivityResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('clear')
                ->requiresConfirmation()
                ->label(trans('filament-logger::messages.actions.clear.label'))
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->action(function (): void {
                    Activity::query()->truncate();

                    Notification::make()
                        ->title(trans('filament-logger::messages.actions.clear.success.title'))
                        ->body(trans('filament-logger::messages.actions.clear.success.body'))
                        ->success()
                        ->send();
                }),
            Actions\Action::make('poll')
                ->requiresConfirmation()
                ->label(trans('filament-logger::messages.actions.poll.label'))
                ->icon(fn () => session()->has('activity_poll') ? 'heroicon-o-x-circle' : 'heroicon-o-check')
                ->color('primary')
                ->action(function () {
                    if (! session()->has('activity_poll')) {
                        session()->put('activity_poll', 2000);

                        Notification::make()
                            ->title(trans('filament-logger::messages.actions.poll.enabled.title'))
                            ->body(trans('filament-logger::messages.actions.poll.enabled.body'))
                            ->success()
                            ->send();
                    } else {
                        session()->forget('activity_poll');

                        Notification::make()
                            ->title(trans('filament-logger::messages.actions.poll.disabled.title'))
                            ->body(trans('filament-logger::messages.actions.poll.disabled.body'))
                            ->success()
                            ->send();
                    }

                    return redirect()->back();
                }),
        ];
    }
}
