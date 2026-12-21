<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Hero;
use App\Models\HeroNotification;
use App\Services\HeroNotificationService;
use App\Models\User;
use App\Support\CurrentCampaign;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ExperienceController extends Controller
{
    public function __construct(private readonly HeroNotificationService $notificationService) {}

    public function showExperiencesForm()
    {
        $campaignId = $this->currentCampaign()->id();

        $activeUsers = $this->activeUsersWithHeroes($campaignId);

        return view('Panel.experience.experience_forms', compact('activeUsers'));
    }

    public function saveExperience(Request $request): void
    {
        $campaignId = $this->currentCampaign()->id();
        $commonExp = $request->get('commonExperience', 0);
        $notifications = [];

        // Formularz przysyła tylko wypełnione pola, a PD wspólne należą się całej drużynie.
        if ($commonExp != 0) {
            foreach ($this->activeUsersWithHeroes($campaignId) as $user) {
                $heroId = $user['hero']->id;
                $notifications[$heroId] = [
                    'hero_id' => $heroId,
                    'added_amount' => $commonExp,
                    'additional_note' => '',
                ];
            }
        }
        foreach ($request->get('heroesExperience', []) as $heroId => $experience) {
            $notifications[$heroId] = [
                'hero_id' => $heroId,
                'added_amount' => $commonExp + $experience,
                'additional_note' => '',
            ];
        }
        foreach ($request->get('heroesNotes', []) as $heroId => $note) {
            $notifications[$heroId] ??= ['hero_id' => $heroId, 'added_amount' => $commonExp];
            $notifications[$heroId]['additional_note'] = $note;
        }

        $allowedHeroIds = Hero::where('campaign_id', $campaignId)
            ->whereIn('id', array_keys($notifications))
            ->pluck('id')
            ->all();

        try {
            foreach ($notifications as $heroId => $notification) {
                if (!in_array((int) $heroId, $allowedHeroIds, true)) {
                    continue;
                }
                //TODO:: Zmniejszyć ilość zapytań
                $amount = (int) $notification['added_amount'];
                // COALESCE, bo obie kolumny są nullable, a NULL + n dałoby NULL.
                Hero::query()->where('id', $heroId)->update([
                    'current_experience' => DB::raw("COALESCE(current_experience, 0) + {$amount}"),
                    'all_experience' => DB::raw("COALESCE(all_experience, 0) + {$amount}"),
                ]);
                $this->notificationService->send((int) $heroId, HeroNotification::TYPE_EXPERIENCE, [
                    'amount' => $amount,
                    'note' => (string) $notification['additional_note'],
                ]);
            }
        } catch (\Throwable $exception) {
            \Log::error('Error during updating experience. Transaction rolled back.');
            \Log::error($exception);
        }
    }

    /**
     * Gracze widoczni w formularzu rozdawania PD wraz z ich bohaterami w kampanii.
     */
    private function activeUsersWithHeroes(int $campaignId): Collection
    {
        return User::select('id', 'name')
            ->whereHas('campaignMemberships', fn ($q) => $q->where('campaign_id', $campaignId))
            ->where('is_active', 1)
            ->get()
            ->map(function (User $user) use ($campaignId) {
                $hero = Hero::select('id', 'user_id', 'name', 'current_experience')
                    ->where('campaign_id', $campaignId)
                    ->where('user_id', $user->id)
                    ->first();

                return $hero ? ['id' => $user->id, 'name' => $user->name, 'hero' => $hero] : null;
            })
            ->filter()
            ->values();
    }
}
