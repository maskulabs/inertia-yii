<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaYii\Tests\Flash;

use MaskuLabs\InertiaPsr\Flash\Flash as CoreFlash;
use MaskuLabs\InertiaYii\Flash\Flash;
use PHPUnit\Framework\TestCase;
use Yiisoft\Session\Flash\Flash as YiiFlash;
use Yiisoft\Session\SessionInterface;

final class FlashTest extends TestCase
{
    public function test_pull_removes_the_flash_immediately(): void
    {
        $session = $this->makeSession();
        $flash = new Flash(new YiiFlash($session), $session);
        $flash->set('message', 'saved');

        $this->assertSame('saved', $flash->pull('message'));
        $this->assertNull($flash->get('message'));
        $this->assertNull($flash->pull('message'));
    }

    public function test_replace_does_not_extend_the_lifetime_of_an_accessed_flash(): void
    {
        $session = $this->makeSession();
        $flash = new Flash(new YiiFlash($session), $session);
        $flash->set('message', 'saved');
        $flash->set('other', 'untouched');

        $this->assertSame('saved', $flash->get('message'));
        $flash->replace('message', 'updated');

        $this->assertSame('updated', $flash->get('message'));

        // A fresh native flash instance simulates the next request.
        $next = new Flash(new YiiFlash($session), $session);
        $this->assertNull($next->get('message'));
        $this->assertSame('untouched', $next->get('other'));
    }

    public function test_replace_does_not_mark_an_unread_flash_as_accessed(): void
    {
        $session = $this->makeSession();
        $flash = new Flash(new YiiFlash($session), $session);
        $flash->set('message', 'saved');
        $flash->replace('message', 'updated');

        $next = new Flash(new YiiFlash($session), $session);
        $this->assertSame('updated', $next->get('message'));

        $last = new Flash(new YiiFlash($session), $session);
        $this->assertNull($last->get('message'));
    }

    public function test_replace_preserves_expiration_without_access(): void
    {
        $session = $this->makeSession();
        $yiiFlash = new YiiFlash($session);
        $flash = new Flash($yiiFlash, $session);
        $yiiFlash->set('message', 'saved', false);

        $flash->replace('message', 'updated');

        $next = new YiiFlash($session);
        $this->assertTrue($next->has('message'));

        $last = new YiiFlash($session);
        $this->assertFalse($last->has('message'));
    }

    public function test_replace_does_not_create_new_flash_messages(): void
    {
        $session = $this->makeSession();
        $flash = new Flash(new YiiFlash($session), $session);
        $flash->replace('missing', 'value');

        $this->assertNull($flash->get('missing'));
    }

    public function test_reflash_retains_accessed_messages_for_the_next_request(): void
    {
        $session = $this->makeSession();
        $flash = new Flash(new YiiFlash($session), $session);
        $flash->set('message', 'saved');
        $this->assertSame('saved', $flash->get('message'));

        $flash->reflash();

        $next = new Flash(new YiiFlash($session), $session);
        $this->assertSame('saved', $next->get('message'));
    }

    public function test_remember_pulled_merges_values_per_key_without_storing_them_in_the_session(): void
    {
        $session = $this->makeSession();
        $flash = new Flash(new YiiFlash($session), $session);

        $flash->rememberPulled('first', ['notice' => 'old', 'keep' => 'value']);
        $flash->rememberPulled('second', ['notice' => 'other']);
        $flash->rememberPulled('first', ['notice' => 'new']);

        $this->assertNull($flash->get('first'));
        $this->assertNull($flash->get('second'));
        $this->assertSame(['notice' => 'new', 'keep' => 'value'], $flash->pullRemembered('first'));
        $this->assertSame([], $flash->pullRemembered('first'));
        $this->assertSame(['notice' => 'other'], $flash->pullRemembered('second'));
    }

    public function test_reset_clears_remembered_values_without_removing_session_flash(): void
    {
        $session = $this->makeSession();
        $flash = new Flash(new YiiFlash($session), $session);
        $flash->set('message', 'saved');
        $flash->rememberPulled('first', ['previous' => 'value']);
        $flash->rememberPulled('second', ['previous' => 'other']);

        $flash->reset();

        $this->assertSame([], $flash->pullRemembered('first'));
        $this->assertSame([], $flash->pullRemembered('second'));
        $this->assertSame('saved', $flash->get('message'));

        $flash->rememberPulled('first', ['current' => 'value']);
        $this->assertSame(['current' => 'value'], $flash->pullRemembered('first'));
    }

    public function test_core_flash_restores_pulled_page_data_using_the_adapter(): void
    {
        $session = $this->makeSession();
        $adapter = new Flash(new YiiFlash($session), $session);
        $flash = new CoreFlash($adapter);
        $flash->flash(['notice' => 'old', 'keep' => 'value']);

        $this->assertSame(['notice' => 'old', 'keep' => 'value'], $flash->pullFlashedForPage());
        $this->assertSame([], $flash->getFlashed());

        $flash->flash('notice', 'new');

        // A separate stateless core service can restore data from the same adapter.
        new CoreFlash($adapter)->reflashPulled();

        $this->assertSame(['notice' => 'new', 'keep' => 'value'], $flash->pullFlashed());
        $flash->reflashPulled();
        $this->assertSame([], $flash->getFlashed());
    }

    private function makeSession(): SessionInterface
    {
        $data = [];
        $session = $this->createStub(SessionInterface::class);
        $session->method('getId')->willReturn('session-id');
        $session->method('get')->willReturnCallback(static function (string $key, mixed $default = null) use (&$data): mixed {
            return $data[$key] ?? $default;
        });
        $session->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$data): void {
            $data[$key] = $value;
        });

        return $session;
    }
}
