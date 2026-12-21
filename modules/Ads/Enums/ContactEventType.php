<?php

namespace Modules\Ads\Enums;

/**
 * The `ad_contact_events.type` values (D34): "show number" (`reveal`), and a press on WhatsApp or call.
 */
enum ContactEventType: string
{
    case Reveal = 'reveal';
    case Whatsapp = 'whatsapp';
    case Call = 'call';
}
