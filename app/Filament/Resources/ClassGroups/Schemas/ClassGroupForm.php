<?php

namespace App\Filament\Resources\ClassGroups\Schemas;

use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ClassGroupForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Identification & Programme de la Classe'))
                    ->description(__('Définissez le niveau d’études, la modalité et la ville d’accueil de cette promotion.'))
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Intitulé de la Promotion / Classe'))
                            ->placeholder(__('Ex: Promo Brasília — A1 Intensif Mars 2026'))
                            ->required(),

                        Grid::make(2)->schema([
                            Select::make('level_id')
                                ->label(__('Niveau de Langue (CECRL)'))
                                ->relationship('level', 'name')
                                ->preload()
                                ->required(),

                            Select::make('study_mode')
                                ->label(__('Modalité d’Enseignement'))
                                ->options([
                                    'in_person_brazil'    => __('Présentiel Brésil (Visa VITEM IV)'),
                                    'visitor_visa_brazil' => __('Présentiel Brésil (Visa Visiteur)'),
                                    'remote_home_country' => __('En Ligne (Pays d’origine)'),
                                ])
                                ->default('in_person_brazil')
                                ->required(),
                        ]),

                        Grid::make(2)->schema([
                            Select::make('brazil_city_id')
                                ->label(__('Ville d’Accueil au Brésil'))
                                ->relationship('city', 'name')
                                ->placeholder(__('Sélectionner une ville (ex: Brasília)'))
                                ->preload(),

                            Select::make('rhythm')
                                ->label(__('Rythme d’Apprentissage'))
                                ->options([
                                    'day' => __('Cours de Jour (Intensif)'),
                                    'evening' => __('Cours du Soir (Régulier)'),
                                ])
                                ->default('day')
                                ->required(),
                        ]),
                    ]),

                Section::make(__('Enseignant & Calendrier Pédagogique'))
                    ->description(__('Affectation du professeur et dates des sessions de cours.'))
                    ->schema([
                        Select::make('teacher_id')
                            ->label(__('Professeur / Enseignant Référent'))
                            ->options(function () {
                                return User::whereIn('role', ['teacher', 'admin'])
                                    ->get()
                                    ->mapWithKeys(function ($u) {
                                        $name = $u->profile ? trim("{$u->profile->first_name} {$u->profile->last_name}") : $u->email;
                                        return [$u->id => "{$name} ({$u->email})"];
                                    });
                            })
                            ->searchable()
                            ->preload()
                            ->placeholder(__('Sélectionner un professeur certifié')),

                        Grid::make(2)->schema([
                            DatePicker::make('starts_on')
                                ->label(__('Date de Début des Cours')),

                            DatePicker::make('ends_on')
                                ->label(__('Date de Fin de Session')),
                        ]),

                        Toggle::make('is_active')
                            ->label(__('Classe active (ouverte aux inscriptions)'))
                            ->default(true)
                            ->required(),
                    ]),
            ]);
    }
}
