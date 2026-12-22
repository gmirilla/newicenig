<?php

namespace App\Filament\Resources\ExamTiers\Pages;

use App\Filament\Resources\ExamTiers\ExamTierResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditExamTier extends EditRecord
{
    protected static string $resource = ExamTierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
