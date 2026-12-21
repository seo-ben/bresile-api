<?php

namespace App\Filament\Resources\VisaApplications\Pages;

use App\Filament\Resources\VisaApplications\VisaApplicationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListVisaApplications extends ListRecords
{
    protected static string $resource = VisaApplicationResource::class;

    public function getTitle(): string
    {
        return 'Dossiers Visa Consulaire VITEM IV';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('Nouveau Dossier Visa'))
                ->icon('heroicon-m-plus')
                ->modalHeading(__('Nouveau Dossier de Visa Consulaire'))
                ->modalDescription(__('Rattachez un étudiant et son inscription pour le suivi du visa étudiant VITEM IV.'))
                ->modalSubmitActionLabel(__('Créer le Dossier Visa'))
                ->modalCancelActionLabel(__('Annuler'))
                ->modalWidth('2xl')
                ->createAnother(false),
        ];
    }
}
