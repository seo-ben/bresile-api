<?php

namespace App\Filament\Resources\UserNotifications;

use App\Filament\Resources\UserNotifications\Pages\ListUserNotifications;
use App\Models\User;
use App\Models\UserNotification;
use BackedEnum;
use Filament\Actions\DeleteAction;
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

class UserNotificationResource extends Resource
{
    protected static \UnitEnum|string|null $navigationGroup = 'Communication & Suivi';
    protected static ?int $navigationSort = 1;

    protected static ?string $model = UserNotification::class;
    protected static ?string $slug = 'notifications';
    protected static ?string $navigationLabel = 'Notifications Étudiants';
    protected static ?string $pluralModelLabel = 'Notifications Étudiants (App + E-mail)';
    protected static ?string $modelLabel = 'Notification';
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell-alert';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Envoyer une Notification (Portail + E-mail)')
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('user_id')
                                ->label('Destinataire (Étudiant)')
                                ->options(fn () => User::with('profile')
                                    ->where('role', 'student')
                                    ->orderByDesc('id')
                                    ->get()
                                    ->mapWithKeys(fn ($u) => [
                                        $u->id => trim(($u->profile?->first_name ?? '') . ' ' . ($u->profile?->last_name ?? '')) . " ({$u->email})",
                                    ]))
                                ->searchable()
                                ->required(),

                            Select::make('action_tab')
                                ->label('Section ciblée dans le portail')
                                ->options([
                                    'overview' => 'Mon Espace (Accueil)',
                                    'courses'  => 'Mes Cours & Assiduité',
                                    'payments' => 'Mes Paiements & Échéances',
                                    'visa'     => 'Visa & Documents',
                                    'requests' => 'Mes Demandes',
                                ])
                                ->default('overview')
                                ->required(),
                        ]),

                        Grid::make(2)->schema([
                            TextInput::make('title')
                                ->label('Titre de la notification')
                                ->placeholder('Ex: Votre document officiel est disponible')
                                ->maxLength(180)
                                ->required(),

                            Select::make('tone')
                                ->label('Type / Couleur')
                                ->options([
                                    'info'    => 'Information (Bleu)',
                                    'success' => 'Succès / Validation (Vert)',
                                    'warning' => 'Alerte / Rappel (Orange)',
                                    'danger'  => 'Important / Refus (Rouge)',
                                ])
                                ->default('info')
                                ->required(),
                        ]),

                        Textarea::make('body')
                            ->label('Message complet')
                            ->rows(4)
                            ->required()
                            ->columnSpanFull(),

                        Toggle::make('send_email_now')
                            ->label('Envoyer également par e-mail')
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('user.email')
                    ->label('Étudiant')
                    ->searchable()
                    ->weight('bold'),

                TextColumn::make('title')
                    ->label('Titre')
                    ->searchable()
                    ->wrap(),

                TextColumn::make('tone')
                    ->label('Type')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'success' => 'success',
                        'warning' => 'warning',
                        'danger'  => 'danger',
                        default   => 'info',
                    }),

                IconColumn::make('email_sent')
                    ->label('E-mail')
                    ->boolean(),

                IconColumn::make('read_at')
                    ->label('Lue')
                    ->boolean(fn ($record): bool => $record->read_at !== null),

                TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->recordActions([
                DeleteAction::make()->label('Supprimer'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUserNotifications::route('/'),
        ];
    }
}
