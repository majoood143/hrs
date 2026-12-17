<?php

namespace App\Enums;

/** What the WhatsApp check found (WhatsAppHealth). Labels and advice: admin_whatsapp.health.*. */
enum WhatsAppState: string
{
    /** nothing uses WhatsApp, or the Evolution API is not set up */
    case Off = 'off';
    case NoInstance = 'no_instance';
    case Unreachable = 'unreachable';
    case BadKey = 'bad_key';
    case Disconnected = 'disconnected';
    /** the session says it is open, but messages do not go out */
    case SendingFails = 'sending_fails';
    case Ok = 'ok';

    public function isFault(): bool
    {
        return $this !== self::Off && $this !== self::Ok;
    }

    public function label(): string
    {
        return __('admin_whatsapp.health.states.'.$this->value);
    }

    public function advice(): string
    {
        return __('admin_whatsapp.health.advice.'.$this->value);
    }
}
