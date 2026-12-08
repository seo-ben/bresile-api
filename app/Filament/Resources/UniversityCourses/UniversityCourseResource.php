<?php

namespace App\Filament\Resources\UniversityCourses;

use App\Filament\Resources\UniversityCourses\Pages\ListUniversityCourses;
use App\Models\Level;
use App\Models\PartnerUniversity;
use App\Models\UniversityCourse;
use App\Services\CurrencyService;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UniversityCourseResource extends Resource
{
    protected static \UnitEnum|string|null $navigationGroup = 'Pédagogie & Académique';
    protected static ?int $navigationSort = 3;

    protected static ?string $model = UniversityCourse::class;
    protected static ?string $slug = 'university-courses';
    protected static ?string $navigationLabel = 'Cours par Université';
    protected static ?string $pluralModelLabel = 'Cours par Université';
    protected static ?string $modelLabel = 'Cours Universitaire';
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Cours Disponible par Université')
                    ->description('Chargez les cours proposés par chaque université ou région au Brésil. L’étudiant choisit son cours dans son portail avant de pouvoir payer.')
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('partner_university_id')
                                ->label('Université Partenaire')
                                ->options(fn () => PartnerUniversity::orderBy('position')->get()->mapWithKeys(
                                    fn ($u) => [$u->id => "{$u->sigle} — {$u->name} ({$u->city})"]
                                ))
                                ->searchable()
                                ->live()
                                ->afterStateUpdated(function ($state, $set, $get) {
                                    if ($state && ! $get('region')) {
                                        $uni = PartnerUniversity::find($state);
                                        if ($uni) {
                                            $set('region', trim($uni->city . ($uni->state ? " — {$uni->state}" : '')));
                                        }
                                    }
                                })
                                ->required(),

                            TextInput::make('region')
                                ->label('Ville / Région au Brésil')
                                ->placeholder('Ex: Brasília — Distrito Federal')
                                ->maxLength(120)
                                ->required(),
                        ]),

                        Grid::make(2)->schema([
                            TextInput::make('title')
                                ->label('Intitulé du Cours')
                                ->placeholder('Ex: Portugais Intensif A1 — Campus UnB')
                                ->maxLength(180)
                                ->required(),

                            Select::make('level_id')
                                ->label('Niveau CECRL associé (Optionnel)')
                                ->options(fn () => Level::orderBy('position')->pluck('name', 'id'))
                                ->placeholder('Tous niveaux'),
                        ]),

                        Grid::make(3)->schema([
                            TextInput::make('duration_label')
                                ->label('Durée & Volume Horaire')
                                ->placeholder('Ex: 3 mois · 20h / semaine')
                                ->default('3 mois · 20h / semaine')
                                ->maxLength(100),

                            DatePicker::make('start_date')
                                ->label('Prochaine Date de Rentrée')
                                ->displayFormat('d/m/Y')
                                ->placeholder('Ex: 15/01/2027'),

                            TextInput::make('max_seats')
                                ->label('Nombre de Places Disponibles')
                                ->numeric()
                                ->minValue(1)
                                ->default(15)
                                ->placeholder('Ex: 15'),
                        ]),

                        Select::make('study_mode')
                            ->label('Modalité compatible')
                            ->options([
                                'all'                 => 'Toutes modalités (Présentiel & En ligne)',
                                'in_person_brazil'    => 'Présentiel Brésil (Visa VITEM IV)',
                                'visitor_visa_brazil' => 'Présentiel Brésil (Visa Visiteur)',
                                'remote_home_country' => '100 % En Ligne',
                            ])
                            ->default('all')
                            ->required(),

                        Textarea::make('description')
                            ->label('Description & Contenu du Cours')
                            ->rows(3)
                            ->placeholder('Présentez les objectifs pédagogiques, les avantages du campus et l’accompagnement inclus.')
                            ->columnSpanFull(),

                        FileUpload::make('cover_image_path')
                            ->label('Image de couverture du cours')
                            ->image()
                            ->imageEditor()
                            ->disk('public')
                            ->directory('course_covers')
                            ->visibility('public')
                            ->helperText('Affichée sur la carte du cours dans le portail étudiant (format paysage 16:9 recommandé).')
                            ->columnSpanFull(),
                    ]),

                Section::make('Tarification du Cours (Comptant & 3 Tranches)')
                    ->description('Le montant à régler par l’étudiant dans son portail est directement basé sur le prix de ce cours.')
                    ->schema([
                        Grid::make(3)->schema([
                            TextInput::make('price')
                                ->label('Prix Total du Cours (Comptant)')
                                ->numeric()
                                ->required()
                                ->live(onBlur: true)
                                ->helperText(fn ($get) => $get('price') ? CurrencyService::getConversionHelper((float) $get('price'), $get('currency') ?: 'EUR') : ''),

                            Select::make('currency')
                                ->label('Devise')
                                ->options([
                                    'EUR' => 'EUR (€) — Euro',
                                    'XOF' => 'XOF (FCFA) — Franc CFA',
                                    'BRL' => 'BRL (R$) — Real Brésilien',
                                ])
                                ->default('EUR')
                                ->live()
                                ->required(),

                            TextInput::make('position')
                                ->label('Ordre d’affichage')
                                ->numeric()
                                ->default(fn () => (int) UniversityCourse::max('position') + 1),
                        ]),

                        Grid::make(3)->schema([
                            TextInput::make('installment_1_amount')
                                ->label('Tranche 1 (Optionnel)')
                                ->numeric()
                                ->placeholder('Auto si vide')
                                ->live(onBlur: true)
                                ->helperText(fn ($get) => $get('installment_1_amount') ? CurrencyService::getConversionHelper((float) $get('installment_1_amount'), $get('currency') ?: 'EUR') : 'Calcul auto sur le prix'),

                            TextInput::make('installment_2_amount')
                                ->label('Tranche 2 (Optionnel)')
                                ->numeric()
                                ->placeholder('Auto si vide')
                                ->live(onBlur: true)
                                ->helperText(fn ($get) => $get('installment_2_amount') ? CurrencyService::getConversionHelper((float) $get('installment_2_amount'), $get('currency') ?: 'EUR') : 'Calcul auto sur le prix'),

                            TextInput::make('installment_3_amount')
                                ->label('Tranche 3 (Optionnel)')
                                ->numeric()
                                ->placeholder('Auto si vide')
                                ->live(onBlur: true)
                                ->helperText(fn ($get) => $get('installment_3_amount') ? CurrencyService::getConversionHelper((float) $get('installment_3_amount'), $get('currency') ?: 'EUR') : 'Calcul auto sur le prix'),
                        ]),

                        Toggle::make('is_active')
                            ->label('Cours actif et visible aux étudiants')
                            ->default(true),
                    ]),

                Section::make('Accès Pédagogique (Débloqué après Paiement)')
                    ->description('Supports de cours (PDF / Audio), lien de visioconférence Zoom / Google Meet et emploi du temps. Ces ressources se débloquent automatiquement pour l’étudiant dès la confirmation de son paiement.')
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('meeting_url')
                                ->label('Lien de Visioconférence (Zoom / Google Meet)')
                                ->url()
                                ->placeholder('https://meet.google.com/xxx-xxxx-xxx')
                                ->maxLength(255),

                            TextInput::make('room_label')
                                ->label('Salle / Pavillon (Présentiel)')
                                ->placeholder('Ex: Campus Principal — Salle B-204')
                                ->maxLength(120),
                        ]),

                        TextInput::make('schedule_days')
                            ->label('Résumé des Jours & Horaires')
                            ->placeholder('Ex: Lun / Mer / Ven (09h–13h) · Mar / Jeu (18h30–21h30)')
                            ->maxLength(180),

                        Repeater::make('schedule_sessions')
                            ->label('Emploi du Temps / Séances')
                            ->schema([
                                Grid::make(4)->schema([
                                    TextInput::make('day')
                                        ->label('Jour(s)')
                                        ->placeholder('Ex: Lundi')
                                        ->required(),

                                    TextInput::make('time')
                                        ->label('Horaire')
                                        ->placeholder('Ex: 09h00 – 13h00')
                                        ->required(),

                                    Select::make('shift')
                                        ->label('Créneau')
                                        ->options([
                                            'day'     => 'Cours du jour',
                                            'evening' => 'Cours du soir',
                                        ])
                                        ->default('day')
                                        ->required(),

                                    TextInput::make('location')
                                        ->label('Salle ou Visio')
                                        ->placeholder('Ex: Salle B-204 / Zoom'),
                                ]),
                            ])
                            ->defaultItems(0)
                            ->addActionLabel('Ajouter une séance')
                            ->collapsible()
                            ->columnSpanFull(),

                        Repeater::make('materials')
                            ->label('Supports de Cours (PDF, Audio, Vidéo)')
                            ->schema([
                                Grid::make(2)->schema([
                                    TextInput::make('title')
                                        ->label('Titre du support')
                                        ->placeholder('Ex: Manuel Portugais A1 — Unité 1')
                                        ->required(),

                                    Select::make('type')
                                        ->label('Type de ressource')
                                        ->options([
                                            'pdf'   => '📄 Document PDF',
                                            'audio' => '🎧 Fichier Audio (MP3 / WAV)',
                                            'video' => '🎬 Vidéo / Replay',
                                            'link'  => '🔗 Lien externe',
                                        ])
                                        ->default('pdf')
                                        ->required(),
                                ]),

                                Grid::make(2)->schema([
                                    FileUpload::make('file_path')
                                        ->label('Fichier à télécharger (PDF / Audio)')
                                        ->disk('public')
                                        ->directory('course_materials')
                                        ->visibility('public')
                                        ->fetchFileInformation(false)
                                        ->previewable(false)
                                        ->openable()
                                        ->downloadable(),

                                    TextInput::make('external_url')
                                        ->label('OU Lien externe (Drive / YouTube / Audio)')
                                        ->url()
                                        ->placeholder('https://...'),
                                ]),
                            ])
                            ->defaultItems(0)
                            ->addActionLabel('Ajouter un support de cours')
                            ->collapsible()
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->columns([
                ImageColumn::make('cover_image_path')
                    ->label('Image')
                    ->disk('public')
                    ->width(64)
                    ->height(40)
                    ->defaultImageUrl(null),

                TextColumn::make('university.sigle')
                    ->label('Université')
                    ->badge()
                    ->color('primary')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('title')
                    ->label('Intitulé du Cours')
                    ->weight('bold')
                    ->wrap()
                    ->searchable(),

                TextColumn::make('region')
                    ->label('Région / Ville')
                    ->searchable()
                    ->color('gray'),

                TextColumn::make('level.code')
                    ->label('Niveau')
                    ->badge()
                    ->color('info')
                    ->placeholder('Tous'),

                TextColumn::make('start_date')
                    ->label('Rentrée')
                    ->date('d/m/Y')
                    ->placeholder('À définir')
                    ->sortable(),

                TextColumn::make('max_seats')
                    ->label('Places')
                    ->state(function ($record): string {
                        $max = (int) ($record->max_seats ?? 0);
                        if ($max <= 0) {
                            return 'Illimité';
                        }
                        $taken = $record->enrollments()->count();
                        $left = max(0, $max - $taken);
                        return "{$left} / {$max} places";
                    })
                    ->badge()
                    ->color(fn ($record): string => ((int) ($record->max_seats ?? 15) - $record->enrollments()->count()) <= 3 ? 'danger' : 'success'),

                TextColumn::make('price')
                    ->label('Prix du Cours')
                    ->state(fn ($record): string => CurrencyService::formatInActiveCurrency((float) $record->price, $record->currency ?? 'EUR'))
                    ->description(fn ($record): string => CurrencyService::formatSubEquivalents((float) $record->price, $record->currency ?? 'EUR'))
                    ->weight('bold')
                    ->color('success')
                    ->sortable(),

                IconColumn::make('is_active')
                    ->label('Actif')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('partner_university_id')
                    ->label('Filtrer par Université')
                    ->relationship('university', 'sigle'),
            ])
            ->recordAction(EditAction::class)
            ->recordActions([
                EditAction::make()
                    ->label('Modifier')
                    ->modalWidth('3xl'),
                DeleteAction::make()
                    ->label('Supprimer'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUniversityCourses::route('/'),
        ];
    }
}
