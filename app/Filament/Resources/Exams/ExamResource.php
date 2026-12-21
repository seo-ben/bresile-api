<?php

namespace App\Filament\Resources\Exams;


use App\Filament\Concerns\HasAdminPermissions;
use App\Filament\Concerns\HasTranslatedResourceLabels;
use App\Filament\Resources\Exams\Pages\CreateExam;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Resources\Exams\Pages\ListExams;
use App\Filament\Resources\Exams\Schemas\ExamForm;
use App\Filament\Resources\Exams\Tables\ExamsTable;
use App\Models\Exam;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ExamResource extends Resource
{
    use HasAdminPermissions;
    use HasTranslatedResourceLabels;

    protected static \UnitEnum|string|null $navigationGroup = "Pédagogie & Classes";
    protected static ?int $navigationSort = 5;

    protected static ?string $model = Exam::class;
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = "Examens & Épreuves";
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    public static function form(Schema $schema): Schema
    {
        return ExamForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ExamsTable::configure($table);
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
            'index' => ListExams::route('/'),
        ];
    }
}
