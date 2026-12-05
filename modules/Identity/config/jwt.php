<?php

/*
 * Identity module JWT settings (no env values: those stay in config/jwt.php,
 * because env() only works inside the root config directory).
 * Access tokens are short; refresh tokens are our own (see ADR 0003).
 */
return [
    'ttl' => 15,
    'lock_subject' => true,
    'blacklist_enabled' => true,
];
