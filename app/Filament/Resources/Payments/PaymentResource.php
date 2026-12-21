<?php

namespace App\Filament\Resources\Payments;


use App\Filament\Concerns\HasAdminPermissions;
use App\Filament\Concerns\HasTranslatedResourceLabels;
use App\Filament\Resources\Payments\Pages\CreatePayment;
use App\Filament\Resources\Payments\Pages\EditPayment;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Payments\Schemas\PaymentForm;
use App\Filament\Resources\Payments\Tables\PaymentsTable;
use App\Models\Payment;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PaymentResource extends Resource
{
    use HasAdminPermissions;
    use HasTranslatedResourceLabels;

    protected static \UnitEnum|string|null $navigationGroup = "Finances & Trésorerie";
    protected static ?int $navigationSort = 1;

    protected static ?string $model = Payment::class;
    protected static ?string $recordTitleAttribute = 'gateway_reference';
    protected static ?string $navigationLabel = 'Paiements & Virements';
    protected static ?string $pluralModelLabel = 'Paiements & Virements';

    public static function getGloballySearchableAttributes(): array
    {
        return ['gateway_reference', 'student_payment_reference', 'student.email', 'student.profile.first_name', 'student.profile.last_name'];
    }

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    public static function form(Schema $schema): Schema
    {
        return PaymentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PaymentsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayments::route('/'),
        ];
    }
}
