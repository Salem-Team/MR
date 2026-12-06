<?php

namespace Tests\Unit;

use App\Enums\NotificationPriority;
use App\Notifications\SystemNotification;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Unit test: SystemNotification structure (via, toArray) without Laravel app.
 */
class SystemNotificationTest extends TestCase
{
    #[Test]
    public function via_returns_database_channel(): void
    {
        $n = new SystemNotification('info', 'T', 'M', null, null, null, 'normal', null);
        $notifiable = new stdClass;
        $this->assertSame(['database'], $n->via($notifiable));
    }

    #[Test]
    public function to_array_contains_required_keys(): void
    {
        $n = new SystemNotification(
            'warning',
            'عنوان',
            'رسالة',
            '/path',
            'عرض',
            ['key' => 'value'],
            NotificationPriority::HIGH->value,
            'tabler-alert'
        );
        $notifiable = new stdClass;
        $data = $n->toArray($notifiable);
        $this->assertSame('warning', $data['type']);
        $this->assertSame('عنوان', $data['title']);
        $this->assertSame('رسالة', $data['message']);
        $this->assertSame('/path', $data['action_url']);
        $this->assertSame('عرض', $data['action_label']);
        $this->assertSame(['key' => 'value'], $data['meta']);
        $this->assertSame('high', $data['priority']);
        $this->assertSame('tabler-alert', $data['icon']);
    }

    #[Test]
    public function invalid_type_falls_back_to_activity(): void
    {
        $n = new SystemNotification('invalid', 'T', 'M', null, null, null, 'normal', null);
        $notifiable = new stdClass;
        $data = $n->toArray($notifiable);
        $this->assertSame('activity', $data['type']);
    }

    #[Test]
    public function meta_null_becomes_empty_array(): void
    {
        $n = new SystemNotification('info', 'T', 'M', null, null, null, 'normal', null);
        $notifiable = new stdClass;
        $data = $n->toArray($notifiable);
        $this->assertIsArray($data['meta']);
        $this->assertSame([], $data['meta']);
    }
}
