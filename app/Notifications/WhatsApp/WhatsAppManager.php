<?php

namespace App\Notifications\WhatsApp;

use App\Notifications\WhatsApp\Drivers\FakeWhatsAppDriver;
use App\Notifications\WhatsApp\Drivers\LogWhatsAppDriver;
use Illuminate\Support\Manager;

/**
 * Resolves the configured WhatsApp driver (config/whatsapp.php).
 *
 * Real provider drivers (BD-34) are added in Phase 20 as create{Name}Driver().
 *
 * @method WhatsAppDriver driver(?string $driver = null)
 */
class WhatsAppManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return (string) $this->config->get('whatsapp.driver', 'log');
    }

    protected function createLogDriver(): WhatsAppDriver
    {
        return new LogWhatsAppDriver;
    }

    protected function createFakeDriver(): WhatsAppDriver
    {
        return new FakeWhatsAppDriver;
    }
}
