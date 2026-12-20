<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Hero;
use App\Models\Skill;
use App\Models\User;
use App\Services\ChatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChatHeroSkillsTest extends TestCase
{
    use RefreshDatabase;

    public function test_roll_adds_bonus_of_the_chosen_specialization(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $campaign = Campaign::create([
            'name' => 'Kampania testowa',
            'owner_id' => $user->id,
            'invite_code' => Str::random(10),
        ]);
        $hero = Hero::create([
            'user_id' => $user->id,
            'campaign_id' => $campaign->id,
            'name' => 'Bohater testowy',
            'race' => 'Człowiek',
        ]);
        Skill::insert([
            'name' => 'Wiedza testowa',
            'type' => 'ZAAWANSOWANA',
            'characteristic' => 'Int',
            'description' => 'Opis testowy',
        ]);
        $skill = Skill::where('name', 'Wiedza testowa')->firstOrFail();
        $hero->skills()->attach($skill->id, ['additional_skill_name' => 'Imperium', 'hurdled' => true]);
        $hero->skills()->attach($skill->id, ['additional_skill_name' => 'Kislev', 'hurdled' => true, 'first_level' => true, 'second_level' => true]);
        $imperium = $hero->skills()->wherePivot('additional_skill_name', 'Imperium')->firstOrFail();

        $service = app(ChatService::class);
        $chosen = json_decode($service->rollSkill($user, $skill->id, $campaign->id, 10, heroSkillId: $imperium->pivot->id)->text, true);
        $best = json_decode($service->rollSkill($user, $skill->id, $campaign->id, 10)->text, true);

        $this->assertSame(['Wiedza testowa (Imperium)', 0, 10], [$chosen['skill'], $chosen['skill_bonus'], $chosen['effective_value']]);
        $this->assertSame(['Wiedza testowa (Kislev)', 20, 30], [$best['skill'], $best['skill_bonus'], $best['effective_value']]);
    }

    public function test_lists_every_specialization_of_a_skill(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $campaign = Campaign::create([
            'name' => 'Kampania testowa',
            'owner_id' => $user->id,
            'invite_code' => Str::random(10),
        ]);
        $hero = Hero::create([
            'user_id' => $user->id,
            'campaign_id' => $campaign->id,
            'name' => 'Bohater testowy',
            'race' => 'Człowiek',
        ]);
        Skill::insert([
            'name' => 'Wiedza testowa',
            'type' => 'ZAAWANSOWANA',
            'characteristic' => 'Int',
            'description' => 'Opis testowy',
        ]);
        $skill = Skill::where('name', 'Wiedza testowa')->firstOrFail();
        foreach (['Imperium', 'Kislev'] as $specialization) {
            $hero->skills()->attach($skill->id, ['additional_skill_name' => $specialization, 'hurdled' => true]);
        }

        $options = collect(app(ChatService::class)->getSkillsForHero($user, $campaign->id)['skills'])
            ->where('id', $skill->id);

        $this->assertEqualsCanonicalizing(['Imperium', 'Kislev'], $options->pluck('additional_name')->all());
        $this->assertCount(2, $options->pluck('key')->unique());
    }
}
