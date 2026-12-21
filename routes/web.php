<?php

use App\Http\Controllers\AssetsController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CombatController;
use App\Http\Controllers\CriticalHitsController;
use App\Http\Controllers\ArmorsController;
use App\Http\Controllers\CharactersController;
use App\Http\Controllers\HeroNotificationController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DrawingsController;
use App\Http\Controllers\Panel\CampaignController as PanelCampaignController;
use App\Http\Controllers\Panel\FortunePointsController;
use App\Http\Controllers\HomepageController;
use App\Http\Controllers\NpcActionsController;
use App\Http\Controllers\Panel\ExperienceController;
use App\Http\Controllers\Panel\PurchaseController;
use App\Http\Controllers\Panel\SuperadminController;
use App\Http\Controllers\Panel\SuperadminHeroesController;
use App\Http\Controllers\Panel\SuperadminUsersController;
use App\Http\Controllers\ProfessionsController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\RulesController;
use App\Http\Controllers\SkillsAndTalentsController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\TokensController;
use App\Http\Controllers\WeaponsController;
use Illuminate\Support\Facades\Route;
Auth::routes(['verify' => true]);

Route::group(['prefix' => 'bronie'], function () {
    Route::get('/', [WeaponsController::class, 'index'])->name('weapons.index');
    Route::get('/get-weapons', [WeaponsController::class, 'getWeapons'])->name('weapons.get-weapons');
});
Route::group(['prefix' => 'opancerzenie'], function () {
    Route::get('/', [ArmorsController::class, 'index'])->name('armors.index');
    Route::get('/get-armors', [ArmorsController::class, 'getArmors'])->name('armors.get-armors');
});
Route::group(['prefix' => 'umiejetnosci'], function () {
    Route::get('/', [SkillsAndTalentsController::class, 'skillsIndex'])->name('skills-and-talents.skills-index');
    Route::get('/get-skills', [SkillsAndTalentsController::class, 'getSkills'])->name('skills-and-talents.get-skills');
});

Route::group(['prefix' => 'zdolnosci'], function () {
    Route::get('/', [SkillsAndTalentsController::class, 'talentsIndex'])->name('skills-and-talents.talents-index');
    Route::get('/get-talents', [SkillsAndTalentsController::class, 'getTalents'])->name('skills-and-talents.get-talents');
});

Route::group(['prefix' => 'zasady-ogolne'], function () {
    Route::get('/', [RulesController::class, 'index'])->name('rules.index');
    Route::get('/{slug}/pdf', [RulesController::class, 'pdf'])->name('rules.pdf');
    Route::get('/{slug}', [RulesController::class, 'show'])->name('rules.show');
});

Route::group(['prefix' => 'zaklecia'], function () {
    Route::get('/', [\App\Http\Controllers\SpellsController::class, 'spellsIndex'])->name('spells.spells-index');
    Route::get('/get-spells', [\App\Http\Controllers\SpellsController::class, 'getSpells'])->name('spells.get-spells');
});

Route::get('/get-footer-text', [HomepageController::class, 'getFooterText'])->name('get-footer-text');

// Wybór/tworzenie/dołączanie do kampanii — wymaga tylko zalogowania, bo to właśnie
// tu trafia user bez wybranej (lub bez żadnej) kampanii.
Route::middleware(['auth', 'verified'])->prefix('kampanie')->group(function () {
    Route::get('/', [CampaignController::class, 'index'])->name('campaigns.index');
    Route::post('/', [CampaignController::class, 'store'])->name('campaigns.store');
    Route::post('/dolacz', [CampaignController::class, 'join'])->name('campaigns.join');
    Route::get('/dolacz/{code}', [CampaignController::class, 'joinByLink'])->name('campaigns.join-by-link');
    Route::post('/{campaign}/wybierz', [CampaignController::class, 'switch'])->name('campaigns.switch');
});

Route::middleware(['auth', 'verified', 'campaign.selected'])->group(function (){
    Route::get('/', function () {
        return redirect('/karta-postaci/' . Auth::user()->getAuthIdentifier());
    })->name('home');

    Route::group(['prefix' => 'statystyki'], function () {
        Route::get('/', [StatisticsController::class, 'index'])->name('statistics.index');
    });

    Route::group(['prefix' => 'karta-postaci'], function () {
        Route::get('/{id}', [CharactersController::class, 'index'])->name('character-sheet.index');
        Route::get('/{id}/get-hero', [CharactersController::class, 'getHero'])->name('character-sheet.get-hero');
        Route::post('/{hero}/update-hero', [CharactersController::class, 'updateHero'])->name('character-sheet.update-hero');
        Route::post('/{hero}/update-description', [CharactersController::class, 'updateDescription'])->name('character-sheet.update-description');
        Route::post('/{hero}/update-characteristic', [CharactersController::class, 'updateCharacteristic'])->name('character-sheet.update-characteristic');

        Route::post('/{hero}/add-weapon', [CharactersController::class, 'addWeapon'])->name('character-sheet.add-weapon');
        Route::post('/{hero}/edit-weapon', [CharactersController::class, 'editWeapon'])->name('character-sheet.edit-weapon');
        Route::post('/{hero}/drop-weapon', [CharactersController::class, 'dropWeapon'])->name('character-sheet.drop-weapon');
        Route::post('/{hero}/unequip-weapon', [CharactersController::class, 'unequipWeapon'])->name('character-sheet.unequip-weapon');

        Route::post('/{hero}/add-armor', [CharactersController::class, 'addArmor'])->name('character-sheet.add-armor');
        Route::post('/{hero}/drop-armor', [CharactersController::class, 'dropArmor'])->name('character-sheet.drop-armor');
        Route::post('/{hero}/unequip-armor', [CharactersController::class, 'unequipArmor'])->name('character-sheet.unequip-armor');

        Route::post('/{hero}/update-skill', [CharactersController::class, 'updateSkill'])->name('character-sheet.update-skill');

        Route::post('/{hero}/add-talent', [CharactersController::class, 'addTalent'])->name('character-sheet.add-talent');
        Route::post('/{hero}/drop-talent', [CharactersController::class, 'dropTalent'])->name('character-sheet.drop-talent');

        Route::post('/{hero}/add-inventory-item', [CharactersController::class, 'addItem'])->name('character-sheet.add-item');
        Route::get('/{hero}/notifications', [HeroNotificationController::class, 'index'])->name('character-sheet.notifications');
        Route::post('/{hero}/notifications/{notification}/read', [HeroNotificationController::class, 'read'])->name('character-sheet.notifications.read');
        Route::post('/{hero}/notifications/{notification}/accept', [HeroNotificationController::class, 'accept'])->name('character-sheet.notifications.accept');
        Route::post('/{hero}/edit-inventory-item', [CharactersController::class, 'editItem'])->name('character-sheet.edit-item');
        Route::post('/{hero}/drop-item-from-inventory', [CharactersController::class, 'dropInventoryItem'])->name('character-sheet.drop-inventory-item');

        Route::patch('/{hero}/spend-fortune-point', [CharactersController::class, 'spendFortunePoint'])->name('character-sheet.spend-fortune-point');
        Route::patch('/{hero}/spend-fate-point', [CharactersController::class, 'spendFatePoint'])->name('character-sheet.spend-fate-point');
        Route::post('/{hero}/log-fortune-point-satisfaction', [CharactersController::class, 'logFortunePointsSatisfaction'])->name('character-sheet.log-fortune-point-satisfaction');
        Route::delete('/{hero}/delete-hero', [CharactersController::class, 'deleteHero'])->name('character-sheet.delete-hero');
    });

    Route::group(['prefix' => 'create-character'], function () {
        Route::post('/', [CharactersController::class, 'createCharacter'])->name('create-character.create-character');
        Route::get('/get-professions/{race}', [CharactersController::class, 'getRaceProfessions'])->name('create-character.get-race-professions');
        Route::get('/get-rolled-profession', [CharactersController::class, 'getRolledProfession'])->name('create-character.get-rolled-profession');
        Route::get('/get-races', [CharactersController::class, 'getRaces'])->name('create-character.get-races');
    });

    Route::group(['prefix' => 'session'], function () {
        Route::get('/', [SessionController::class, 'index'])->name('session.index');
        Route::post('/ping', [SessionController::class, 'pingPlayers'])->name('session.ping-players');
        Route::group(['prefix' => 'tokens'], function () {
            Route::get('/', [TokensController::class, 'getTokens'])->name('tokens.get-tokens');
            Route::patch('/{token}/move', [SessionController::class, 'moveToken'])->name('tokens.move-token');
            Route::patch('/bulk-move', [SessionController::class, 'bulkMove']);
            Route::patch('/{token}/place', [SessionController::class, 'placeToken'])->name('tokens.place');
            Route::patch('/{token}/remove-from-map', [SessionController::class, 'removeTokenFromMap'])->name('tokens.remove-from-map');
            Route::post('/{token}/duplicate', [SessionController::class, 'duplicateToken'])->name('tokens.duplicate');
            Route::patch('/{token}/scale', [SessionController::class, 'scaleToken'])->name('tokens.scale');
            Route::patch('/{token}/wounds', [SessionController::class, 'updateTokenWounds'])->name('tokens.wounds');
            Route::post('/{token}/roll', [CombatController::class, 'rollNpcTest'])->name('tokens.roll-npc-test');
            Route::get('/{token}/actions', [NpcActionsController::class, 'show'])->name('tokens.actions');
            Route::get('/{token}/damage-reduction', [NpcActionsController::class, 'damageReduction'])->name('tokens.damage-reduction');
            Route::post('/{token}/roll-attack', [NpcActionsController::class, 'rollAttack'])->name('tokens.roll-attack');
            Route::post('/{token}/roll-spell', [NpcActionsController::class, 'rollSpell'])->name('tokens.roll-spell');
        });
        Route::group(['prefix' => 'drawings'], function () {
            Route::get('/', [DrawingsController::class, 'getDrawings'])->name('drawings.get-drawings');
            Route::post('/store', [DrawingsController::class, 'storeDrawing'])->name('drawings.store-drawing');
            Route::patch('/{drawingId}', [DrawingsController::class, 'updateDrawing'])->name('drawings.update-drawing');
            Route::patch('/{drawingId}/layer', [DrawingsController::class, 'moveDrawingToLayer'])->name('drawings.move-to-layer');
            Route::delete('/{drawingId}', [DrawingsController::class, 'deleteDrawing'])->name('drawings.delete-drawing');
        });
        Route::get('/assets', [AssetsController::class, 'index'])->name('session.assets.index');
        Route::group(['prefix' => 'heroes'], function () {
            Route::get('/{hero}/proxy', [CombatController::class, 'heroProxySheet']);
            Route::get('/{hero}/damage-reduction', [CombatController::class, 'heroDamageReduction']);
            Route::post('/{hero}/roll', [CombatController::class, 'heroProxyRoll']);
        });
        Route::group(['prefix' => 'combat'], function () {
            Route::get('/', [CombatController::class, 'state']);
            Route::post('/start', [CombatController::class, 'start']);
            Route::post('/roll-npc', [CombatController::class, 'rollNpcInitiative']);
            Route::post('/roll-hero', [CombatController::class, 'rollHeroInitiative']);
            Route::post('/roll-hero-proxy', [CombatController::class, 'rollHeroAsGm']);
            Route::patch('/turn', [CombatController::class, 'setTurn']);
            Route::post('/participants', [CombatController::class, 'addParticipants']);
            Route::patch('/participants/{tokenId}', [CombatController::class, 'setInitiative'])->whereNumber('tokenId');
            Route::delete('/participants/{tokenId}', [CombatController::class, 'removeParticipant'])->whereNumber('tokenId');
            Route::delete('/', [CombatController::class, 'end']);
            Route::get('/board', [CombatController::class, 'boardPositions']);
            Route::post('/board', [CombatController::class, 'updateBoardPositions']);
            Route::get('/board-visible', [CombatController::class, 'boardVisible']);
            Route::post('/board-toggle', [CombatController::class, 'toggleBoard']);
        });
        Route::group(['prefix' => 'chat'], function () {
            Route::get('/', [ChatController::class, 'getMessages'])->name('messages.get-messages');
            Route::get('/avatars', [ChatController::class, 'getAvatars'])->name('messages.avatars');
            Route::post('/send', [ChatController::class, 'sendMessage'])->name('messages.send-message');
            Route::post('/roll-initiative', [ChatController::class, 'rollInitiative'])->name('messages.roll-initiative');
            Route::get('/skills', [ChatController::class, 'getSkillsForRoll'])->name('messages.skills');
            Route::post('/roll-skill', [ChatController::class, 'rollSkill'])->name('messages.roll-skill');
            Route::post('/roll-characteristic', [ChatController::class, 'rollCharacteristic'])->name('messages.roll-characteristic');
            Route::post('/roll-dice', [ChatController::class, 'rollDice'])->name('messages.roll-dice');
            Route::get('/weapons', [ChatController::class, 'getWeaponsForRoll'])->name('messages.weapons');
            Route::post('/roll-attack', [ChatController::class, 'rollAttack'])->name('messages.roll-attack');
            Route::get('/spells', [ChatController::class, 'getSpellsForRoll'])->name('messages.spells');
            Route::post('/roll-spell', [ChatController::class, 'rollSpell'])->name('messages.roll-spell');
            Route::post('/reroll-with-fortune-point', [ChatController::class, 'rerollWithFortunePoint'])->name('messages.reroll-with-fortune-point');
            Route::group(['prefix' => 'private'], function () {
                Route::get('/', [ChatController::class, 'getPrivateMessages'])->name('messages.private.get-messages');
                Route::get('/contacts', [ChatController::class, 'getPrivateContacts'])->name('messages.private.contacts');
                Route::post('/send', [ChatController::class, 'sendPrivateMessage'])->name('messages.private.send-message');
                Route::post('/roll-characteristic', [ChatController::class, 'rollPrivateCharacteristic'])->name('messages.private.roll-characteristic');
                Route::post('/roll-skill', [ChatController::class, 'rollPrivateSkill'])->name('messages.private.roll-skill');
                Route::post('/roll-dice', [ChatController::class, 'rollPrivateDice'])->name('messages.private.roll-dice');
                Route::post('/roll-attack', [ChatController::class, 'rollPrivateAttack'])->name('messages.private.roll-attack');
                Route::post('/roll-spell', [ChatController::class, 'rollPrivateSpell'])->name('messages.private.roll-spell');
            });
        });
    });

    Route::get('/professions/get-professions', [ProfessionsController::class, 'getProfessions'])->name('get-professions');
});

// Kompendium tylko dla MG bieżącej kampanii
Route::get('/trafienia-krytyczne', [CriticalHitsController::class, 'index'])
    ->middleware(['auth', 'verified', 'campaign.selected', 'campaign.gm'])
    ->name('critical-hits.index');

//PANEL MG (kampania bieżąca)
Route::middleware(['auth', 'verified', 'campaign.selected', 'campaign.gm'])->prefix('panel')->group(function (){
    Route::prefix('kampania')->group(function () {
        Route::get('/', [PanelCampaignController::class, 'index'])->name('panel.campaign.index');
        Route::post('/zmien-nazwe', [PanelCampaignController::class, 'rename'])->name('panel.campaign.rename');
        Route::post('/nowy-kod-zaproszenia', [PanelCampaignController::class, 'regenerateInviteCode'])->name('panel.campaign.regenerate-invite-code');
        Route::delete('/czlonkowie/{userId}', [PanelCampaignController::class, 'removeMember'])->name('panel.campaign.remove-member');
    });

    Route::prefix('experience')->group(function () {
        Route::get('/show-experience-form', [ExperienceController::class, 'showExperiencesForm'])->name('panel.experience.show-experiences-form');
        Route::post('/save-experience', [ExperienceController::class, 'saveExperience'])->name('panel.experience.save-experience');
    });
    Route::prefix('fortune-points')->group(function () {
        Route::get('/show-fp-form', [FortunePointsController::class, 'getFortunePointsManagement'])->name('panel.fortune-points.show-fp-management-form');
        Route::post('/assign-fortune-point', [FortunePointsController::class, 'assignFortunePoint'])->name('panel.fortune-points.save-experience');
    });

    Route::prefix('purchases')->group(function () {
        Route::get('/', [PurchaseController::class, 'index'])->name('panel.purchases.make-purchase-form');
        Route::post('/', [PurchaseController::class, 'sendPurchase'])->name('panel.purchases.sen-purchase');
    });

    Route::prefix('assets')->group(function () {
        Route::post('/upload', [AssetsController::class, 'upload'])->name('panel.assets.upload');
        Route::delete('/{id}', [AssetsController::class, 'delete'])->name('panel.assets.delete');
    });

    Route::prefix('tokens')->group(function () {
        Route::get('/', [TokensController::class, 'index'])->name('panel.tokens.index');
        Route::get('/create', [TokensController::class, 'create'])->name('panel.tokens.create');
        Route::post('/store', [TokensController::class, 'store'])->name('panel.tokens.store');
        Route::get('/{id}/edit', [TokensController::class, 'edit'])->name('panel.tokens.edit');
        Route::put('/{id}/update', [TokensController::class, 'update'])->name('panel.tokens.update');
        Route::delete('/{id}/delete', [TokensController::class, 'delete'])->name('panel.tokens.delete');

        Route::get('/get-tokens', [TokensController::class, 'getTokens'])->name('panel.tokens.get-tokens');
        Route::get('/get-token/{token}', [TokensController::class, 'getToken'])->name('panel.tokens.get-token');
    });
});

// PANEL SUPERADMINA — niezależny od bieżącej kampanii; kampanie i bohaterowie tylko do odczytu, użytkownicy z edycją/usuwaniem
Route::middleware(['auth', 'verified', 'superadmin'])->prefix('panel/superadmin')->group(function () {
    Route::get('/', [SuperadminController::class, 'index'])->name('panel.superadmin.index')->can('campaigns.view-all');

    Route::prefix('uzytkownicy')->middleware('can:users.manage')->name('panel.superadmin.users.')->group(function () {
        Route::get('/', [SuperadminUsersController::class, 'index'])->name('index');
        Route::get('/{user}', [SuperadminUsersController::class, 'show'])->name('show')->whereNumber('user');
        Route::get('/{user}/edytuj', [SuperadminUsersController::class, 'edit'])->name('edit')->whereNumber('user');
        Route::put('/{user}', [SuperadminUsersController::class, 'update'])->name('update')->whereNumber('user');
        Route::delete('/{user}', [SuperadminUsersController::class, 'destroy'])->name('destroy')->whereNumber('user');
    });

    Route::get('/bohaterowie/{heroId}', [SuperadminHeroesController::class, 'show'])
        ->name('panel.superadmin.heroes.show')->whereNumber('heroId')->can('campaigns.view-all');

    Route::get('/{campaign}', [SuperadminController::class, 'show'])->name('panel.superadmin.show')->whereNumber('campaign')->can('campaigns.view-all');
});
