<?php

namespace App\Filament\Resources\ExamTiers\Pages;

use App\Filament\Resources\ExamTiers\ExamTierResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListExamTiers extends ListRecords
{
    protected static string $resource = ExamTierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
