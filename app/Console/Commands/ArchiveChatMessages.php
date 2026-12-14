<?php

namespace App\Console\Commands;

use App\Models\Message;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:archive-chat-messages')]
#[Description('Codzienna archiwizacja wiadomości z czatu')]
class ArchiveChatMessages extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        // Model używa SoftDeletes — wiadomości znikają z czatu, ale zostają w bazie.
        Message::query()->delete();
    }
}
