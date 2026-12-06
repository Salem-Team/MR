<?php

namespace Tests\Unit;

use App\Services\IdempotencyService;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class IdempotencyServiceTest extends TestCase
{
    #[Test]
    public function it_returns_null_for_empty_or_whitespace_only_key(): void
    {
        $r = Request::create('/api/v1/clients', 'POST', [], [], [], ['HTTP_X_IDEMPOTENCY_KEY' => '   ']);
        $this->assertNull(IdempotencyService::key($r));
    }

    #[Test]
    public function it_returns_null_when_raw_key_exceeds_max_length(): void
    {
        $r = Request::create('/api/v1/clients', 'POST', [], [], [], [
            'HTTP_X_IDEMPOTENCY_KEY' => str_repeat('x', 513),
        ]);
        $this->assertNull(IdempotencyService::key($r));
    }

    #[Test]
    public function it_normalizes_whitespace_and_produces_stable_fingerprint(): void
    {
        $a = Request::create('/x', 'POST', [], [], [], ['HTTP_X_IDEMPOTENCY_KEY' => '  order-42  ']);
        $b = Request::create('/x', 'POST', [], [], [], ['HTTP_X_IDEMPOTENCY_KEY' => 'order-42']);
        $this->assertSame(IdempotencyService::key($a), IdempotencyService::key($b));
    }

    #[Test]
    public function it_preserves_distinct_keys_that_slug_would_have_collided(): void
    {
        $a = Request::create('/x', 'POST', [], [], [], ['HTTP_X_IDEMPOTENCY_KEY' => 'key+one']);
        $b = Request::create('/x', 'POST', [], [], [], ['HTTP_X_IDEMPOTENCY_KEY' => 'key_one']);
        $this->assertNotSame(IdempotencyService::key($a), IdempotencyService::key($b));
    }

    #[Test]
    public function it_reads_idempotency_key_from_request_input(): void
    {
        $body = Request::create('/x', 'POST', ['idempotency_key' => 'same-key']);
        $header = Request::create('/x', 'POST', [], [], [], ['HTTP_X_IDEMPOTENCY_KEY' => 'same-key']);
        $this->assertSame(IdempotencyService::key($header), IdempotencyService::key($body));
    }
}
