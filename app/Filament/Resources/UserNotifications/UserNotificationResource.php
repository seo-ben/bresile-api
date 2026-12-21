<?php

namespace App\Filament\Resources\UserNotifications;


use App\Filament\Concerns\HasAdminPermissions;
use App\Filament\Concerns\HasTranslatedResourceLabels;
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
    use HasAdminPermissions;
    use HasTranslatedResourceLabels;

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
                Section::make(__('Envoyer une Notification (Portail + E-mail)'))
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('user_id')
                                ->label(__('Destinataire (Étudiant)'))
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
                                ->label(__('Section ciblée dans le portail'))
                                ->options([
                                    'overview' => __('Mon Espace (Accueil)'),
                                    'courses'  => __('Mes Cours & Assiduité'),
                                    'payments' => __('Mes Paiements & Échéances'),
                                    'visa'     => __('Visa & Documents'),
                                    'requests' => __('Mes Demandes'),
                                ])
                                ->default('overview')
                                ->required(),
                        ]),

                        Grid::make(2)->schema([
                            TextInput::make('title')
                                ->label(__('Titre de la notification'))
                                ->placeholder(__('Ex: Votre document officiel est disponible'))
                                ->maxLength(180)
                                ->required(),

                            Select::make('tone')
                                ->label(__('Type / Couleur'))
                                ->options([
                                    'info'    => __('Information (Bleu)'),
                                    'success' => __('Succès / Validation (Vert)'),
                                    'warning' => __('Alerte / Rappel (Orange)'),
                                    'danger'  => __('Important / Refus (Rouge)'),
                                ])
                                ->default('info')
                                ->required(),
                        ]),

                        Textarea::make('body')
                            ->label(__('Message complet'))
                            ->rows(4)
                            ->required()
                            ->columnSpanFull(),

                        Toggle::make('send_email_now')
                            ->label(__('Envoyer également par e-mail'))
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
                    ->label(__('Étudiant'))
                    ->searchable()
                    ->weight('bold'),

                TextColumn::make('title')
                    ->label(__('Titre'))
                    ->searchable()
                    ->wrap(),

                TextColumn::make('tone')
                    ->label(__('Type'))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'success' => 'success',
                        'warning' => 'warning',
                        'danger'  => 'danger',
                        default   => 'info',
                    }),

                IconColumn::make('email_sent')
                    ->label(__('E-mail'))
                    ->boolean(),

                IconColumn::make('read_at')
                    ->label(__('Lue'))
                    ->boolean(fn ($record): bool => $record->read_at !== null),

                TextColumn::make('created_at')
                    ->label(__('Date'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->recordActions([
                DeleteAction::make()->label(__('Supprimer')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUserNotifications::route('/'),
        ];
    }
}
