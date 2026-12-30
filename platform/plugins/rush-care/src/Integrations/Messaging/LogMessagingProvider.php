<?php

namespace Botble\RushCare\Integrations\Messaging;

use Botble\RushCare\Contracts\MessagingProvider;
use Illuminate\Support\Facades\Log;

/** Development provider: writes messages to the Laravel log instead of sending them. */
class LogMessagingProvider implements MessagingProvider
{
    public function send(string $phone, string $text): void
    {
        Log::info('[rush-care message] to '.$phone.': '.$text);
    }
}
