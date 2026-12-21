<?php

namespace App\Filament\Resources\WhatsappLeads;


use App\Filament\Concerns\HasAdminPermissions;
use App\Filament\Concerns\HasTranslatedResourceLabels;
use App\Filament\Resources\WhatsappLeads\Pages\ListWhatsappLeads;
use App\Models\WhatsappLead;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class WhatsappLeadResource extends Resource
{
    use HasAdminPermissions;
    use HasTranslatedResourceLabels;

    protected static \UnitEnum|string|null $navigationGroup = 'Inscriptions & Visas';
    protected static ?int $navigationSort = 6;

    protected static ?string $model = WhatsappLead::class;
    protected static ?string $recordTitleAttribute = 'full_whatsapp';

    protected static ?string $navigationLabel = 'Contacts WhatsApp';
    protected static ?string $pluralModelLabel = 'Contacts WhatsApp';
    protected static ?string $modelLabel = 'Contact WhatsApp';
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-phone-arrow-down-left';

    public static function getGloballySearchableAttributes(): array
    {
        return ['full_whatsapp', 'phone_number', 'country_name', 'admin_note'];
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            WhatsappLead::ensureTableExists();
            $count = WhatsappLead::where('status', 'new')->count();
            return $count > 0 ? (string) $count : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'success';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Coordonnées WhatsApp du Prospect'))
                    ->schema([
                        Grid::make(3)->schema([
                            TextInput::make('dial_code')
                                ->label(__('Indicatif Pays'))
                                ->required(),

                            TextInput::make('country_name')
                                ->label(__('Pays')),

                            TextInput::make('phone_number')
                                ->label(__('Numéro WhatsApp'))
                                ->required(),
                        ]),

                        Grid::make(2)->schema([
                            Select::make('status')
                                ->label(__('Statut de Suivi'))
                                ->options([
                                    'new'       => __('Nouveau (À contacter)'),
                                    'contacted' => __('Contacté sur WhatsApp'),
                                    'enrolled'  => __('Converti / Inscrit'),
                                ])
                                ->default('new')
                                ->required(),

                            Select::make('locale')
                                ->label(__('Langue choisie sur le site'))
                                ->options([
                                    'fr' => __('Français (FR)'),
                                    'en' => __('Anglais (EN)'),
                                    'pt' => __('Portugais du Brésil (PT-BR)'),
                                ])
                                ->default('fr'),
                        ]),

                        Textarea::make('admin_note')
                            ->label(__('Note de Suivi Administrateur'))
                            ->placeholder(__('Ex: Contacté sur WhatsApp, intéressé par le Niveau A1 à Brasília...'))
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        WhatsappLead::ensureTableExists();

        return $table
            ->columns([
                TextColumn::make('full_whatsapp')
                    ->label(__('Numéro WhatsApp'))
                    ->weight('bold')
                    ->copyable()
                    ->copyMessage('Numéro copié !')
                    ->url(fn (WhatsappLead $record): string => 'https://wa.me/' . preg_replace('/[^0-9]/', '', $record->full_whatsapp), shouldOpenInNewTab: true)
                    ->color('success')
                    ->icon('heroicon-m-chat-bubble-oval-left-ellipsis')
                    ->searchable(),

                TextColumn::make('country_name')
                    ->label(__('Pays / Indicatif'))
                    ->formatStateUsing(fn (?string $state, WhatsappLead $record): string => $state ? "{$state} ({$record->dial_code})" : $record->dial_code)
                    ->searchable(),

                TextColumn::make('locale')
                    ->label(__('Langue'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => strtoupper($state ?: 'FR'))
                    ->color('info'),

                TextColumn::make('status')
                    ->label(__('Statut'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'new'       => __('Nouveau'),
                        'contacted' => __('Contacté'),
                        'enrolled'  => __('Inscrit'),
                        default     => ucfirst($state),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'new'       => 'warning',
                        'contacted' => 'info',
                        'enrolled'  => 'success',
                        default     => 'gray',
                    }),

                TextColumn::make('admin_note')
                    ->label(__('Note Admin'))
                    ->limit(40)
                    ->placeholder('—'),

                TextColumn::make('created_at')
                    ->label(__('Reçu le'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->recordAction(EditAction::class)
            ->recordActions([
                EditAction::make()
                    ->label(__('Traiter'))
                    ->modalHeading(__('Suivi du Contact WhatsApp'))
                    ->modalWidth('2xl'),
                DeleteAction::make()
                    ->label(__('Supprimer')),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Statut'))
                    ->options([
                        'new'       => __('Nouveau'),
                        'contacted' => __('Contacté'),
                        'enrolled'  => __('Inscrit'),
                    ]),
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
            'index' => ListWhatsappLeads::route('/'),
        ];
    }
}
