<?php

namespace Botble\RushCare\Contracts;

interface MessagingProvider
{
    /** Sends a short text (SMS/WhatsApp) to a phone number in international format. */
    public function send(string $phone, string $text): void;
}
