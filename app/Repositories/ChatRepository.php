<?php

namespace App\Repositories;

use App\Models\CampaignMember;
use App\Models\Hero;
use App\Models\Message;
use App\Models\Token;
use Illuminate\Database\Eloquent\Collection;

class ChatRepository
{
    public function getMessages(int $campaignId, int $hours): Collection
    {
        return Message::query()
            ->where('campaign_id', $campaignId)
            ->whereNull('recipient_id')
            ->where('created_at', '>=', now()->subHours($hours))
            ->get();
    }

    /**
     * Zdjęcia z tokenów bohaterów. Gracze bez bohatera, tokenu albo obrazka nie mają wpisu —
     * front pokazuje wtedy inicjał.
     *
     * @return array<int, string> user_id => adres obrazka
     */
    public function getAvatars(int $campaignId): array
    {
        return Token::query()
            ->join('heroes', 'heroes.id', '=', 'tokens.hero_id')
            ->where('tokens.campaign_id', $campaignId)
            ->whereNotNull('tokens.image')
            // Przy kilku bohaterach wygrywa najstarszy (ostatni w kolejności nadpisuje wcześniejsze)
            ->orderByDesc('heroes.id')
            ->get(['tokens.*', 'heroes.user_id'])
            ->mapWithKeys(fn (Token $token): array => [$token->user_id => $token->image_url])
            ->all();
    }

    public function saveMessage(int $userId, string $authorName, string $text, int $campaignId, string $type = 'chat', ?string $avatar = null): Message
    {
        return Message::create([
            'user_id' => $userId,
            'author_name' => $authorName,
            'text' => $text,
            'type' => $type,
            'campaign_id' => $campaignId,
            'avatar' => $avatar,
        ]);
    }

    public function getPrivateMessages(int $campaignId, int $userId, int $hours): Collection
    {
        return Message::query()
            ->where('campaign_id', $campaignId)
            ->whereNotNull('recipient_id')
            ->where(function ($query) use ($userId) {
                $query->where('user_id', $userId)->orWhere('recipient_id', $userId);
            })
            ->where('created_at', '>=', now()->subHours($hours))
            ->orderBy('created_at')
            ->get();
    }

    public function savePrivateMessage(
        int $userId,
        int $recipientId,
        string $authorName,
        string $text,
        int $campaignId,
        string $type = 'chat',
    ): Message {
        return Message::create([
            'user_id' => $userId,
            'recipient_id' => $recipientId,
            'author_name' => $authorName,
            'text' => $text,
            'type' => $type,
            'campaign_id' => $campaignId,
        ]);
    }

    /**
     * @return array<int, array{user_id: int, name: string}>
     */
    public function getPrivateContacts(int $campaignId, bool $isGm): array
    {
        if ($isGm) {
            $heroNamesByUserId = Hero::where('campaign_id', $campaignId)->pluck('name', 'user_id');

            return CampaignMember::query()
                ->where('campaign_id', $campaignId)
                ->where('role', CampaignMember::ROLE_PLAYER)
                ->with('user')
                ->get()
                ->map(fn (CampaignMember $member): array => [
                    'user_id' => $member->user_id,
                    'name' => $heroNamesByUserId[$member->user_id] ?? $member->user->name,
                ])
                ->values()
                ->all();
        }

        // Kampania może mieć więcej niż jednego MG — gracz musi widzieć wszystkich, inaczej
        // wiadomość trafia tylko do przypadkowego z nich.
        $gmMembers = CampaignMember::query()
            ->where('campaign_id', $campaignId)
            ->where('role', CampaignMember::ROLE_GM)
            ->with('user')
            ->orderBy('id')
            ->get();

        return $gmMembers
            ->map(fn (CampaignMember $member): array => [
                'user_id' => $member->user_id,
                'name' => $gmMembers->count() > 1 ? "MG: {$member->user->name}" : 'Mistrz Gry',
            ])
            ->all();
    }
}
