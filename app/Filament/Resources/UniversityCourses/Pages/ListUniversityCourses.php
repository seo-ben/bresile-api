<?php

namespace App\Filament\Resources\UniversityCourses\Pages;

use App\Filament\Resources\UniversityCourses\UniversityCourseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListUniversityCourses extends ListRecords
{
    protected static string $resource = UniversityCourseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('Ajouter un Cours'))
                ->icon('heroicon-m-plus-circle')
                ->modalHeading(__('Nouveau Cours Universitaire'))
                ->modalWidth('3xl'),
        ];
    }
}
