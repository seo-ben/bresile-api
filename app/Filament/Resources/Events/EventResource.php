<?php

namespace App\Filament\Resources\Events;


use App\Filament\Concerns\HasAdminPermissions;
use App\Filament\Concerns\HasTranslatedResourceLabels;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Models\Event;
use App\Services\CurrencyService;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EventResource extends Resource
{
    use HasAdminPermissions;
    use HasTranslatedResourceLabels;

    protected static \UnitEnum|string|null $navigationGroup = 'Événements';
    protected static ?int $navigationSort = 1;

    protected static ?string $model = Event::class;
    protected static ?string $slug = 'events';
    protected static ?string $navigationLabel = 'Catalogue Événements';
    protected static ?string $pluralModelLabel = 'Événements';
    protected static ?string $modelLabel = 'Événement';
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Informations Générales de l’Événement'))
                    ->schema([
                        TextInput::make('title')
                            ->label(__('Titre de l’événement'))
                            ->placeholder(__('Ex: Forum International des Étudiants au Brésil'))
                            ->maxLength(190)
                            ->required(),

                        Grid::make(2)->schema([
                            Select::make('event_type')
                                ->label(__('Type d’événement'))
                                ->options([
                                    'online'    => __('💻 En ligne'),
                                    'in_person' => __('📍 En présentiel'),
                                ])
                                ->default('online')
                                ->live()
                                ->required(),

                            DateTimePicker::make('starts_at')
                                ->label(__('Date & Heure'))
                                ->displayFormat('d/m/Y H:i')
                                ->required(),
                        ]),

                        Grid::make(2)->schema([
                            TextInput::make('location')
                                ->label(__('Lieu (Présentiel) ou Plateforme (En ligne)'))
                                ->placeholder(__('Ex: Brasília — Centre de Conférences / Zoom'))
                                ->maxLength(190)
                                ->required(),

                            TextInput::make('meeting_url')
                                ->label(__('Lien de visioconférence (si En ligne)'))
                                ->url()
                                ->placeholder('https://meet.google.com/...')
                                ->visible(fn ($get): bool => $get('event_type') === 'online'),
                        ]),

                        Textarea::make('description')
                            ->label(__('Description de l’événement'))
                            ->rows(3)
                            ->columnSpanFull(),

                        FileUpload::make('cover_image_path')
                            ->label(__('Image de couverture (Optionnel)'))
                            ->disk('public')
                            ->directory('events')
                            ->visibility('public')
                            ->image()
                            ->fetchFileInformation(false)
                            ->previewable(false)
                            ->openable(),
                    ]),

                Section::make(__('Gestion des Invitations & Option Échange'))
                    ->description(__('Activez « Invitation » si cet événement nécessite une invitation payante. Choisissez ensuite si la discussion (Échange) est activée ou si le paiement est direct.'))
                    ->schema([
                        Toggle::make('requires_invitation')
                            ->label(__('Option « Invitation » (Invitation payante requise)'))
                            ->helperText(__('Si désactivé, les utilisateurs peuvent participer librement sans processus d’invitation.'))
                            ->default(false)
                            ->live(),

                        Grid::make(3)->schema([
                            TextInput::make('invitation_price')
                                ->label(__('Prix de l’invitation'))
                                ->numeric()
                                ->minValue(1)
                                ->placeholder(__('Ex: 120'))
                                ->live(onBlur: true)
                                ->helperText(fn ($get) => $get('invitation_price') ? CurrencyService::getConversionHelper((float) $get('invitation_price'), $get('currency') ?: 'EUR') : '')
                                ->required(fn ($get): bool => (bool) $get('requires_invitation'))
                                ->visible(fn ($get): bool => (bool) $get('requires_invitation')),

                            Select::make('currency')
                                ->label(__('Devise'))
                                ->options([
                                    'EUR' => __('EUR (€)'),
                                    'XOF' => __('XOF (FCFA)'),
                                    'BRL' => __('BRL (R$)'),
                                ])
                                ->default('EUR')
                                ->live()
                                ->visible(fn ($get): bool => (bool) $get('requires_invitation')),

                            Toggle::make('allow_exchange')
                                ->label(__('Option « Échange » (Discussion avant paiement)'))
                                ->helperText(__('Activé = acceptation + discussion puis paiement. Désactivé = paiement direct sans discussion.'))
                                ->default(false)
                                ->visible(fn ($get): bool => (bool) $get('requires_invitation')),
                        ]),

                        Toggle::make('is_published')
                            ->label(__('Événement publié et visible aux utilisateurs'))
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'asc')
            ->columns([
                TextColumn::make('title')
                    ->label(__('Événement'))
                    ->weight('bold')
                    ->wrap()
                    ->searchable(),

                TextColumn::make('event_type')
                    ->label(__('Type'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'online' ? __('💻 En ligne') : __('📍 Présentiel'))
                    ->color(fn (string $state): string => $state === 'online' ? 'info' : 'warning'),

                TextColumn::make('starts_at')
                    ->label(__('Date'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                IconColumn::make('requires_invitation')
                    ->label(__('Invitation'))
                    ->boolean(),

                TextColumn::make('invitation_price')
                    ->label(__('Prix Invitation'))
                    ->state(function ($record): string {
                        if (! $record->requires_invitation || ! $record->invitation_price) {
                            return __('Gratuit / Libre');
                        }
                        return CurrencyService::formatInActiveCurrency((float) $record->invitation_price, $record->currency ?: 'EUR');
                    })
                    ->badge()
                    ->color(fn ($record): string => $record->requires_invitation ? 'success' : 'gray'),

                TextColumn::make('allow_exchange')
                    ->label(__('Mode Invitation'))
                    ->badge()
                    ->state(function ($record): string {
                        if (! $record->requires_invitation) {
                            return __('Sans invitation');
                        }
                        return $record->allow_exchange ? __('💬 Échange activé') : __('⚡ Paiement direct');
                    })
                    ->color(fn ($record): string => ! $record->requires_invitation ? 'gray' : ($record->allow_exchange ? 'primary' : 'warning')),

                IconColumn::make('is_published')
                    ->label(__('Publié'))
                    ->boolean(),
            ])
            ->recordAction(EditAction::class)
            ->recordActions([
                EditAction::make()->label(__('Modifier'))->modalWidth('3xl'),
                DeleteAction::make()->label(__('Supprimer')),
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
            'index' => ListEvents::route('/'),
        ];
    }
}
