<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Message;
use App\Models\User;
use App\Repositories\ChatRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ArchiveChatMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_soft_deletes_public_and_private_messages(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $recipient = User::factory()->create(['is_active' => true]);
        $campaign = Campaign::create([
            'name' => 'Kampania testowa',
            'owner_id' => $user->id,
            'invite_code' => Str::random(10),
        ]);
        $chat = app(ChatRepository::class);
        $chat->saveMessage($user->id, $user->name, 'Publiczna', $campaign->id);
        $chat->savePrivateMessage($user->id, $recipient->id, $user->name, 'Prywatna', $campaign->id);

        $this->artisan('app:archive-chat-messages')->assertSuccessful();

        $this->assertCount(0, $chat->getMessages($campaign->id, 24));
        $this->assertCount(0, $chat->getPrivateMessages($campaign->id, $user->id, 24));
        $this->assertSame(2, Message::onlyTrashed()->count());
    }
}
