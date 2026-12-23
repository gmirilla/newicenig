<?php

namespace App\Filament\Resources\UserMemberships\Pages;

use App\Filament\Resources\UserMemberships\UserMembershipResource;
use App\Models\ExamTier;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditUserMembership extends EditRecord
{
    protected static string $resource = UserMembershipResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $newTierId = ($data['exam_tier_id'] ?? null) ? (int) $data['exam_tier_id'] : null;

        // The relationship select may already have updated the record, so compare
        // against the tier recorded in the stored snapshot instead.
        if (($this->record->exam_selection['tier_id'] ?? null) !== $newTierId) {
            $data['exam_selection'] = $newTierId
                ? ExamTier::with('activeExams.prices')->find($newTierId)?->snapshot()
                : null;
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
