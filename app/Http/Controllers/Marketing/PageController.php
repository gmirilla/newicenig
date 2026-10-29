<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\MembershipTier;
use App\Models\Page;
use App\Models\TeamMember;
use App\Settings\GeneralSettings;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PageController extends Controller
{
    public function about(): View
    {
        $page = Page::where('slug', 'about')->where('is_published', true)->first();

        return view('marketing.about', ['page' => $page]);
    }

    public function leadership(): View
    {
        $teamMembers = TeamMember::where('is_current', true)
            ->orderBy('display_order')
            ->get();

        return view('marketing.leadership', ['teamMembers' => $teamMembers]);
    }

    public function membership(): View
    {
        return view('marketing.membership');
    }

    public function diaspora(): View
    {
        // Turned off from Site Settings → Features — the dedicated landing
        // page goes offline entirely, not just hidden from the nav. Diaspora
        // applicants can still pay by bank transfer through the normal join
        // flow either way; this only controls this specific page.
        if (! app(GeneralSettings::class)->diaspora_payments_enabled) {
            throw new NotFoundHttpException;
        }

        $bankAccounts = BankAccount::where('is_active', true)->orderBy('sort_order')->get();

        $tiers = MembershipTier::where('is_active', true)
            ->with('prices')
            ->orderBy('sort_order')
            ->get();

        return view('marketing.diaspora', ['bankAccounts' => $bankAccounts, 'tiers' => $tiers]);
    }
}
