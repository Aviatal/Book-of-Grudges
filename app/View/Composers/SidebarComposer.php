<?php

namespace App\View\Composers;

use Illuminate\View\View;

/**
 * Dane menu bocznego. Liczone tutaj, a nie w EnsureCampaignSelected, bo layout renderuje się
 * też na stronach bez tego middleware'u (kompendium, „Moje kampanie").
 */
class SidebarComposer
{
    public function compose(View $view): void
    {
        $user = auth()->user();
        $memberships = $user?->campaignMemberships()->get();

        // Te same reguły wyboru kampanii co w EnsureCampaignSelected, ale bez zapisu do sesji.
        $membership = $memberships?->firstWhere('campaign_id', session('current_campaign_id'))
            ?? ($memberships?->count() === 1 ? $memberships->first() : null);

        $view->with([
            'navHasCampaign' => $membership !== null,
            'navIsGm'        => $membership?->isGm() ?? false,
            'navHasHero'     => $membership !== null && $user->heroInCampaign($membership->campaign_id) !== null,
        ]);
    }
}
