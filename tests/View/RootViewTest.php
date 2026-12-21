<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaYii\Tests\View;

use PHPUnit\Framework\TestCase;

final class RootViewTest extends TestCase
{
    public function test_page_json_cannot_close_script_element(): void
    {
        $page = [
            'component' => 'Dashboard',
            'props' => ['message' => '</script><script>', 'label' => 'Zażółć'],
        ];

        ob_start();

        try {
            require __DIR__ . '/../../src/resources/app.php';
            $html = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        self::assertIsString($html);
        self::assertSame(1, substr_count($html, '</script>'));
        self::assertSame(1, preg_match('~<script\b[^>]*>(.*?)</script>~s', $html, $matches));
        self::assertStringNotContainsString('<', $matches[1]);
        self::assertStringNotContainsString('>', $matches[1]);
        self::assertSame($page, json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR));
    }
}
