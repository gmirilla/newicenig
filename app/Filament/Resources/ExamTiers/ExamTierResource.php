<?php

namespace App\Filament\Resources\ExamTiers;

use App\Filament\Concerns\RestrictedToAdmins;
use App\Filament\Resources\ExamTiers\Pages\CreateExamTier;
use App\Filament\Resources\ExamTiers\Pages\EditExamTier;
use App\Filament\Resources\ExamTiers\Pages\ListExamTiers;
use App\Filament\Resources\ExamTiers\Schemas\ExamTierForm;
use App\Filament\Resources\ExamTiers\Tables\ExamTiersTable;
use App\Models\ExamTier;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ExamTierResource extends Resource
{
    use RestrictedToAdmins;

    protected static ?string $model = ExamTier::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|\UnitEnum|null $navigationGroup = 'Membership';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return ExamTierForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ExamTiersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExamTiers::route('/'),
            'create' => CreateExamTier::route('/create'),
            'edit' => EditExamTier::route('/{record}/edit'),
        ];
    }
}
