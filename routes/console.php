<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Schedule::command('app:reset-fortune-points')->daily();
Schedule::command('app:archive-chat-messages')->daily();
