<?php

namespace App\Livewire\Portal;

use App\Models\ExamTier;
use App\Models\UserMembership;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class MyExams extends Component
{
    public function getMembershipProperty(): ?UserMembership
    {
        return Auth::user()->currentMembership();
    }

    /** The member's chosen tier and exams as recorded when they applied. */
    public function getSelectionProperty(): ?array
    {
        $membership = $this->membership;

        return $membership?->examSelectionIn($membership->payments()->latest()->value('currency'));
    }

    /** Other active tiers, shown as a read-only reference. */
    public function getOtherTiersProperty()
    {
        return ExamTier::forSelection()
            ->filter(fn (ExamTier $tier) => $tier->activeExams->isNotEmpty() && $tier->id !== $this->membership?->exam_tier_id)
            ->values();
    }

    public function render()
    {
        return view('livewire.portal.my-exams');
    }
}
