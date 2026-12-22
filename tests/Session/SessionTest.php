<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaYii\Tests\Session;

use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaYii\Session\Session;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiisoft\Session\SessionInterface;

#[CoversClass(Session::class)]
final class SessionTest extends TestCase
{
    public function test_previous_url_is_stored_in_the_yii_session(): void
    {
        $url = 'https://app.example.com/orders?page=2';
        $yiiSession = $this->createMock(SessionInterface::class);
        $yiiSession->expects(self::once())->method('set')->with('inertia.previous_url', $url);

        $session = new Session($yiiSession);
        $session->storePreviousLocation(new ServerRequest(uri: $url));
    }

    public function test_previous_url_is_read_without_removing_it(): void
    {
        $url = 'https://app.example.com/orders?page=2';
        $yiiSession = $this->createMock(SessionInterface::class);
        $yiiSession->expects(self::exactly(2))->method('get')->with('inertia.previous_url')->willReturn($url);
        $yiiSession->expects(self::never())->method('pull');

        $session = new Session($yiiSession);

        self::assertSame($url, $session->getPreviousUrl());
        self::assertSame($url, $session->getPreviousUrl());
    }

    #[DataProvider('invalidPreviousUrls')]
    public function test_missing_or_invalid_previous_url_returns_null(mixed $value): void
    {
        $yiiSession = $this->createStub(SessionInterface::class);
        $yiiSession->method('get')->willReturn($value);

        self::assertNull(new Session($yiiSession)->getPreviousUrl());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidPreviousUrls(): iterable
    {
        yield 'missing' => [null];
        yield 'not a string' => [['url' => '/orders']];
    }
}
