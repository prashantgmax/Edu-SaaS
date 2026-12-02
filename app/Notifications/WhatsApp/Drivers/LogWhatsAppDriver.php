<?php

namespace App\Notifications\WhatsApp\Drivers;

use App\Notifications\WhatsApp\WhatsAppDriver;
use App\Notifications\WhatsApp\WhatsAppMessage;
use App\Notifications\WhatsApp\WhatsAppSendResult;
use App\Support\Mask;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Local/testing driver: records that a message *would* be sent.
 *
 * Only the template name, language, masked recipient and the NUMBER of
 * parameters are logged — never parameter values, which may contain OTPs.
 */
final class LogWhatsAppDriver implements WhatsAppDriver
{
    public function send(WhatsAppMessage $message): WhatsAppSendResult
    {
        $id = 'log-'.Str::lower(Str::random(20));

        Log::channel('app')->info('WhatsApp message (log driver, not delivered).', [
            'provider_message_id' => $id,
            'template' => $message->template,
            'language' => $message->language,
            'recipient' => Mask::phone($message->to),
            'parameter_count' => count($message->parameters),
        ]);

        return WhatsAppSendResult::accepted($id);
    }

    public function deliversRealMessages(): bool
    {
        return false;
    }
}
