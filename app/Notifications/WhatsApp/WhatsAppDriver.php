<?php

namespace App\Notifications\WhatsApp;

/**
 * Provider-agnostic WhatsApp Business API driver.
 *
 * The provider / BSP is business decision BD-34. Each provider gets one
 * implementation of this interface; nothing else in the application talks
 * to a WhatsApp provider directly.
 */
interface WhatsAppDriver
{
    public function send(WhatsAppMessage $message): WhatsAppSendResult;

    /**
     * True when this driver delivers real messages (allowed in production).
     */
    public function deliversRealMessages(): bool;
}
