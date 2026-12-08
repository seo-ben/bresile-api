<?php

namespace App\Filament\Resources\EventParticipations\Pages;

use App\Filament\Resources\EventParticipations\EventParticipationResource;
use Filament\Resources\Pages\ListRecords;

class ListEventParticipations extends ListRecords
{
    protected static string $resource = EventParticipationResource::class;
}
