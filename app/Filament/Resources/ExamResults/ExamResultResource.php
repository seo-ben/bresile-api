<?php

namespace App\Filament\Resources\ExamResults;


use App\Filament\Concerns\HasAdminPermissions;
use App\Filament\Concerns\HasTranslatedResourceLabels;
use App\Filament\Resources\ExamResults\Pages\CreateExamResult;
use App\Filament\Resources\ExamResults\Pages\EditExamResult;
use App\Filament\Resources\ExamResults\Pages\ListExamResults;
use App\Filament\Resources\ExamResults\Schemas\ExamResultForm;
use App\Filament\Resources\ExamResults\Tables\ExamResultsTable;
use App\Models\ExamResult;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ExamResultResource extends Resource
{
    use HasAdminPermissions;
    use HasTranslatedResourceLabels;

    protected static \UnitEnum|string|null $navigationGroup = "Pédagogie & Classes";
    protected static ?int $navigationSort = 6;

    protected static ?string $model = ExamResult::class;
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = "Résultats d’Examens";
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-trophy';

    public static function form(Schema $schema): Schema
    {
        return ExamResultForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ExamResultsTable::configure($table);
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
            'index' => ListExamResults::route('/'),
        ];
    }
}
