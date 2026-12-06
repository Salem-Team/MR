<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\NotificationPayloadSanitizer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class NotificationPayloadSanitizerTest extends TestCase
{
    #[Test]
    public function strips_html_from_text_fields(): void
    {
        $out = NotificationPayloadSanitizer::fromStoredArray([
            'type' => 'info',
            'title' => '<b>Hello</b>',
            'message' => '<p class="x">ok</p>',
            'action_label' => '<a href="#">x</a>',
        ]);
        $this->assertSame('Hello', $out['title']);
        $this->assertSame('ok', $out['message']);
        $this->assertSame('x', $out['action_label']);
    }

    #[Test]
    public function rejects_dangerous_action_urls(): void
    {
        $this->assertNull(NotificationPayloadSanitizer::actionUrl('javascript:alert(1)'));
        $this->assertNull(NotificationPayloadSanitizer::actionUrl('data:text/html,<html>'));
        $this->assertNull(NotificationPayloadSanitizer::actionUrl('//evil.com/x'));
        $this->assertNull(NotificationPayloadSanitizer::actionUrl('mailto:test@example.com'));
        $this->assertNull(NotificationPayloadSanitizer::actionUrl('tel:+10000000000'));
        $this->assertSame('/dashboard', NotificationPayloadSanitizer::actionUrl('/dashboard'));
    }

    #[Test]
    public function rejects_absolute_http_without_trusted_app_host(): void
    {
        $this->assertNull(NotificationPayloadSanitizer::actionUrl('https://evil.example/phish'));
    }

    #[Test]
    public function normalizes_unknown_type_and_priority(): void
    {
        $out = NotificationPayloadSanitizer::fromStoredArray([
            'type' => 'not-a-type',
            'priority' => 'mega',
        ]);
        $this->assertSame('activity', $out['type']);
        $this->assertSame('normal', $out['priority']);
    }

    #[Test]
    public function rejects_invalid_icon_tokens(): void
    {
        $out = NotificationPayloadSanitizer::fromStoredArray([
            'icon' => 'tabler-bell',
        ]);
        $this->assertSame('tabler-bell', $out['icon']);

        $out2 = NotificationPayloadSanitizer::fromStoredArray([
            'icon' => '<img>',
        ]);
        $this->assertNull($out2['icon']);
    }

    #[Test]
    public function preserves_arabic_plain_text(): void
    {
        $title = 'تم إنشاء الفاتورة';
        $out = NotificationPayloadSanitizer::fromStoredArray([
            'title' => $title,
            'message' => 'التفاصيل هنا',
        ]);
        $this->assertSame($title, $out['title']);
        $this->assertSame('التفاصيل هنا', $out['message']);
    }
}
