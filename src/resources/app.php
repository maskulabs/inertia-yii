<?php

declare(strict_types=1);

use MaskuLabs\InertiaPsr\Ssr\Response;
use Yiisoft\Html\Html;
use Yiisoft\Json\Json;
use Yiisoft\View\WebView;

/**
 * @var WebView $this
 * @var array $page
 * @var Response|null $ssrResponse
 */

if ($ssrResponse !== null) {
    echo $ssrResponse->body;
    return;
}

echo Html::script(
    Json::encode($page, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_HEX_TAG),
    [
        'data-page' => 'app',
        'type' => 'application/json',
    ],
);
echo Html::div(
    '',
    [
        'id' => 'app',
    ],
);
