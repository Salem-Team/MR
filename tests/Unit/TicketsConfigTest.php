<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TicketsConfigTest extends TestCase
{
    #[Test]
    public function reply_message_max_chars_is_clamped(): void
    {
        $v = (int) config('tickets.reply_message_max_chars');
        $this->assertGreaterThanOrEqual(1, $v);
        $this->assertLessThanOrEqual(65535, $v);
    }

    #[Test]
    public function text_max_chars_is_clamped(): void
    {
        $v = (int) config('tickets.text_max_chars');
        $this->assertGreaterThanOrEqual(1, $v);
        $this->assertLessThanOrEqual(65535, $v);
    }
}
