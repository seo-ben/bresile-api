<?php

namespace App\Filament\Resources\EnrollmentSteps;


use App\Filament\Concerns\HasAdminPermissions;
use App\Filament\Concerns\HasTranslatedResourceLabels;
use App\Filament\Resources\EnrollmentSteps\Pages\ListEnrollmentSteps;
use App\Models\EnrollmentStep;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EnrollmentStepResource extends Resource
{
    use HasAdminPermissions;
    use HasTranslatedResourceLabels;

    protected static \UnitEnum|string|null $navigationGroup = 'Configuration & CMS';
    protected static ?int $navigationSort = 4;

    protected static ?string $model = EnrollmentStep::class;
    protected static ?string $slug = 'enrollment-steps';
    protected static ?string $navigationLabel = 'Schéma des Étapes';
    protected static ?string $pluralModelLabel = 'Schéma des Étapes d’Inscription';
    protected static ?string $modelLabel = 'Étape du Schéma';
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Bloc d’Étape du Schéma Architectural'))
                    ->description(__('Définissez le numéro, le titre, l’icône et les embranchements. Le schéma sur la page d’accueil se redessine et se traduit automatiquement (FR / EN / PT).'))
                    ->schema([
                        Grid::make(3)->schema([
                            TextInput::make('position')
                                ->label(__('Ordre / Numéro'))
                                ->numeric()
                                ->default(fn () => (int) EnrollmentStep::max('position') + 1)
                                ->required(),

                            Select::make('icon')
                                ->label(__('Icône'))
                                ->options([
                                    'file-signature' => __('📝 Formulaire / Inscription'),
                                    'compass'        => __('🧭 Parcours / Orientation'),
                                    'credit-card'    => __('💳 Paiement / Carte'),
                                    'passport'       => __('🛂 Visa / Consulat'),
                                    'plane-departure'=> __('✈️ Voyage / Départ'),
                                    'graduation-cap' => __('🎓 Diplôme / Université'),
                                    'shield-halved'  => __('🛡️ Garantie 85 %'),
                                    'building-columns'=> __('🏛️ Campus / École'),
                                ])
                                ->default('file-signature')
                                ->required(),

                            Select::make('accent_color')
                                ->label(__('Couleur d’accent'))
                                ->options([
                                    'navy'    => __('Bleu Marine (Institutionnel)'),
                                    'emerald' => __('Vert Émeraude (Brésil)'),
                                    'sky'     => __('Bleu Ciel'),
                                    'amber'   => __('Orange / Or'),
                                ])
                                ->default('emerald')
                                ->required(),
                        ]),

                        TextInput::make('title')
                            ->label(__('Titre de l’étape (en Français)'))
                            ->placeholder(__('Ex: Inscription & Dossier en Ligne'))
                            ->required()
                            ->maxLength(160),

                        TextInput::make('subtitle')
                            ->label(__('Description courte (en Français)'))
                            ->placeholder(__('Ex: Création de votre espace étudiant et choix du niveau CECRL.'))
                            ->maxLength(255),

                        Repeater::make('branches_json')
                            ->label(__('Embranchements / Sous-options affichés sous le bloc (Optionnel)'))
                            ->addActionLabel(__('Ajouter une branche'))
                            ->schema([
                                Grid::make(3)->schema([
                                    TextInput::make('label')
                                        ->label(__('Libellé de la branche'))
                                        ->placeholder(__('Ex: Visa Accordé → Arrivée au Brésil'))
                                        ->required()
                                        ->columnSpan(2),

                                    Select::make('tone')
                                        ->label(__('Couleur pastille'))
                                        ->options([
                                            'emerald' => __('Vert (Succès / Brésil)'),
                                            'sky'     => __('Bleu (Information)'),
                                            'amber'   => __('Orange (Option)'),
                                            'rose'    => __('Rouge / Garantie 85%'),
                                        ])
                                        ->default('emerald')
                                        ->required(),
                                ]),
                            ])
                            ->collapsible()
                            ->defaultItems(0),

                        Toggle::make('is_active')
                            ->label(__('Afficher cette étape dans le schéma public'))
                            ->default(true)
                            ->required(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        EnrollmentStep::ensureTableExists();

        return $table
            ->reorderable('position')
            ->defaultSort('position', 'asc')
            ->columns([
                TextColumn::make('position')
                    ->label(__('N°'))
                    ->badge()
                    ->formatStateUsing(fn ($state): string => str_pad((string) $state, 2, '0', STR_PAD_LEFT))
                    ->color('primary')
                    ->sortable(),

                TextColumn::make('title')
                    ->label(__('Titre de l’Étape'))
                    ->weight('bold')
                    ->description(fn (EnrollmentStep $record): string => $record->subtitle ?? '')
                    ->searchable(),

                TextColumn::make('branches_json')
                    ->label(__('Branches'))
                    ->state(fn (EnrollmentStep $record): string => is_array($record->branches_json) && count($record->branches_json) > 0 ? count($record->branches_json) . ' branche(s)' : __('Directe'))
                    ->badge()
                    ->color('info'),

                IconColumn::make('is_active')
                    ->label(__('Actif'))
                    ->boolean(),
            ])
            ->recordAction(EditAction::class)
            ->recordActions([
                EditAction::make()
                    ->label(__('Modifier'))
                    ->modalHeading(__('Modifier l’Étape du Schéma'))
                    ->modalSubmitActionLabel(__('Enregistrer'))
                    ->modalWidth('3xl'),
                DeleteAction::make()->label(__('Supprimer')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label(__('Supprimer la sélection')),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEnrollmentSteps::route('/'),
        ];
    }
}
