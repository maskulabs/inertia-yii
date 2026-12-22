<?php

declare(strict_types=1);

use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\InertiaInterface;
use MaskuLabs\InertiaPsr\Middleware\Middleware;
use MaskuLabs\InertiaPsr\Response\ResponseFactoryInterface;
use MaskuLabs\InertiaPsr\Response\StreamFactoryInterface;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;
use MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolver;
use MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolverInterface;
use MaskuLabs\InertiaPsr\Service\FlashResolver\FlashResolver;
use MaskuLabs\InertiaPsr\Service\FlashResolver\FlashResolverInterface;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolver;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolverInterface;
use MaskuLabs\InertiaPsr\Service\PropsResolver\BroadcastPropsResolverInterface;
use MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolver;
use MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolverInterface;
use MaskuLabs\InertiaPsr\Session\SessionInterface;
use MaskuLabs\InertiaPsr\Ssr\GatewayInterface;
use MaskuLabs\InertiaPsr\Ssr\HttpGateway;
use MaskuLabs\InertiaYii\Flash\Flash;
use MaskuLabs\InertiaYii\Inertia;
use MaskuLabs\InertiaYii\Response\ResponseFactory;
use MaskuLabs\InertiaYii\Response\StreamFactory;
use MaskuLabs\InertiaYii\Service\CallableResolver;
use MaskuLabs\InertiaYii\Session\Session;
use Yiisoft\Cookies\Cookie;
use Yiisoft\Csrf\CsrfTokenInterface;
use Yiisoft\Definitions\DynamicReference;
use Yiisoft\Definitions\Reference;
use Yiisoft\RequestProvider\RequestProviderInterface;

/* @var $params array */

return [
    StreamFactoryInterface::class => StreamFactory::class,
    ResponseFactoryInterface::class => ResponseFactory::class,

    SessionInterface::class => Session::class,
    FlashInterface::class => [
        'class' => Flash::class,
        'reset' => function (): void {
            $this->reset();
        },
    ],

    FlashResolverInterface::class => FlashResolver::class,
    PageResolverInterface::class => PageResolver::class,
    PropsResolver::class => [
        'class' => PropsResolver::class,
    ],
    PropsResolverInterface::class => Reference::to(PropsResolver::class),
    BroadcastPropsResolverInterface::class => Reference::to(PropsResolver::class),
    CallableResolverInterface::class => CallableResolver::class,
    CustomPropResolverInterface::class => CustomPropResolver::class,

    GatewayInterface::class => [
        'class' => HttpGateway::class,
        '__construct()' => [
            'enabled' => $params['maskulabs/inertia-yii']['gateway']['enabled'],
            'devMode' => $params['maskulabs/inertia-yii']['gateway']['devMode'],
            'url' => $params['maskulabs/inertia-yii']['gateway']['url'],
            'timeout' => $params['maskulabs/inertia-yii']['gateway']['timeout'],
            'throwOnError' => $params['maskulabs/inertia-yii']['gateway']['throwOnError'],
        ],
        'reset' => function () use ($params): void {
            $this->enabled = $params['maskulabs/inertia-yii']['gateway']['enabled'];
            $this->configureRequestUsing();
        },
    ],

    Middleware::class => [
        'class' => Middleware::class,
        '__construct()' => [
            'storePreviousUrl' => $params['maskulabs/inertia-yii']['storePreviousUrl'],
        ],
    ],

    InertiaInterface::class => [
        'class' => Inertia::class,
        '__construct()' => [
            'request' => Reference::to(RequestProviderInterface::class),
            'csrfCookie' => \is_array($params['maskulabs/inertia-yii']['csrfCookie'])
                ? DynamicReference::to(
                    static fn(CsrfTokenInterface $csrfToken): Closure => static fn(): Cookie
                        => new Cookie(...$params['maskulabs/inertia-yii']['csrfCookie'])->withRawValue($csrfToken->getValue()),
                )
                : $params['maskulabs/inertia-yii']['csrfCookie'],
            'gateway' => Reference::to(GatewayInterface::class),
            'preserveBigIntegers' => $params['maskulabs/inertia-yii']['preserveBigIntegers'],
            'broadcastPropsResolver' => Reference::to(BroadcastPropsResolverInterface::class),
        ],
        'setRootView()' => [
            $params['maskulabs/inertia-yii']['rootView'],
        ],
        'reset' => function () use ($params): void {
            $this->reset($params['maskulabs/inertia-yii']['rootView']);
        },
    ],
];
