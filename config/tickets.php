<?php

declare(strict_types=1);

/**
 * Ticket module limits (aligned with DB text columns where applicable).
 */
return [
    /*
    | Max length for ticket reply body (validation + UI). Clamped 1..65535 for typical MySQL TEXT.
    | Override: TICKET_REPLY_MESSAGE_MAX_CHARS in .env
    */
    'reply_message_max_chars' => max(1, min(65535, (int) env('TICKET_REPLY_MESSAGE_MAX_CHARS', 65535))),

    /*
    | Description, resolution notes, and other multi-line ticket fields (MySQL TEXT).
    | Override: TICKET_TEXT_MAX_CHARS in .env
    */
    'text_max_chars' => max(1, min(65535, (int) env('TICKET_TEXT_MAX_CHARS', 65535))),
];
