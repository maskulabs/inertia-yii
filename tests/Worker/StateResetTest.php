<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaYii\Tests\Worker;

use Closure;
use CurlHandle;
use HttpSoft\Message\ResponseFactory as PsrResponseFactory;
use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\Flash\Flash as CoreFlash;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\InertiaInterface;
use MaskuLabs\InertiaPsr\Response\ResponseFactoryInterface;
use MaskuLabs\InertiaPsr\Response\ResponseInterface;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use MaskuLabs\InertiaPsr\Service\PropsResolver\BroadcastPropsResolverInterface;
use MaskuLabs\InertiaPsr\Session\SessionInterface;
use MaskuLabs\InertiaPsr\Ssr\GatewayInterface;
use MaskuLabs\InertiaPsr\Ssr\HttpGateway;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface as PsrResponseFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionProperty;
use Yiisoft\Csrf\CsrfTokenInterface;
use Yiisoft\Di\Container;
use Yiisoft\Di\ContainerConfig;
use Yiisoft\Di\StateResetter;
use Yiisoft\Http\Header;
use Yiisoft\RequestProvider\RequestProvider;
use Yiisoft\RequestProvider\RequestProviderInterface;
use Yiisoft\Session\Flash\Flash as YiiFlash;
use Yiisoft\Session\Flash\FlashInterface as YiiFlashInterface;
use Yiisoft\Session\SessionInterface as YiiSessionInterface;

#[CoversNothing]
final class StateResetTest extends TestCase
{
    public function test_worker_reuses_services_without_reusing_request_state(): void
    {
        $params = require __DIR__ . '/../../config/params.php';
        $params['maskulabs/inertia-yii']['rootView'] = '/configured.php';
        $params['maskulabs/inertia-yii']['gateway']['enabled'] = true;
        $params['maskulabs/inertia-yii']['preserveBigIntegers'] = true;
        $definitions = require __DIR__ . '/../../config/di-web.php';

        $firstRequest = new ServerRequest(uri: '/first', headers: ['Referer' => '/first-form']);
        $secondRequest = new ServerRequest(uri: '/second', headers: [
            'X-Inertia' => 'true',
            'Referer' => '/second-form',
        ]);
        $requestProvider = new RequestProvider();
        $requestProvider->set($firstRequest);

        $csrfToken = $this->createMock(CsrfTokenInterface::class);
        $csrfToken->expects(self::exactly(2))->method('getValue')->willReturnOnConsecutiveCalls('first-token', 'second-token');

        $cookies = [];
        $response = $this->createMock(ResponseInterface::class);
        $response->expects(self::exactly(2))
            ->method('withAddedHeader')
            ->willReturnCallback(static function (string $name, string $value) use (&$cookies, $response): ResponseInterface {
                $cookies[] = [$name, $value];
                return $response;
            });

        $renders = [];
        $responseFactory = $this->createMock(ResponseFactoryInterface::class);
        $responseFactory->expects(self::exactly(2))
            ->method('createResponse')
            ->willReturnCallback(static function (
                ServerRequestInterface $request,
                Page $page,
                string $rootView,
            ) use (&$renders, $response): ResponseInterface {
                $renders[] = [$request, $page, $rootView];
                return $response;
            });

        $container = new Container(ContainerConfig::create()->withDefinitions([
            InertiaInterface::class => $definitions[InertiaInterface::class],
            GatewayInterface::class => $definitions[GatewayInterface::class],
            RequestProviderInterface::class => $requestProvider,
            PsrResponseFactoryInterface::class => new PsrResponseFactory(),
            ResponseFactoryInterface::class => $responseFactory,
            SessionInterface::class => $this->createStub(SessionInterface::class),
            CallableResolverInterface::class => new CallableResolver(),
            CoreFlash::class => new CoreFlash($this->createStub(FlashInterface::class)),
            BroadcastPropsResolverInterface::class => $this->createStub(BroadcastPropsResolverInterface::class),
            CsrfTokenInterface::class => $csrfToken,
        ]));

        $inertia = $container->get(InertiaInterface::class);
        self::assertInstanceOf(InertiaInterface::class, $inertia);
        $gateway = $container->get(GatewayInterface::class);
        self::assertInstanceOf(HttpGateway::class, $gateway);

        $inertia->share('user', 'first-user');
        $inertia->version('first-version');
        $inertia->encryptHistory();
        $inertia->setRootView('/first-view.php');
        $inertia->resolveUrlUsing(static fn(): string => '/custom');
        $inertia->transformComponentUsing(static fn(): string => 'FirstComponent');
        $inertia->disableSsr();
        $inertia->configureSsrRequestUsing(static function (CurlHandle $handle): void {});

        // Inspect the gateway state without contacting an SSR server.
        $enabled = new ReflectionProperty(HttpGateway::class, 'enabled');
        $configurator = new ReflectionProperty(HttpGateway::class, 'requestConfigurator');
        self::assertFalse($enabled->getValue($gateway));
        self::assertInstanceOf(Closure::class, $configurator->getValue($gateway));

        self::assertSame('/first-form', $inertia->back()->getHeaderLine('Location'));
        self::assertSame(302, $inertia->location('/next')->getStatusCode());
        $inertia->render('Example');

        // Run the same reset callbacks as a persistent Yii worker after emitting the response.
        $resetter = $container->get(StateResetter::class);
        self::assertInstanceOf(StateResetter::class, $resetter);
        $resetter->reset();

        $requestProvider->set($secondRequest);
        self::assertSame($inertia, $container->get(InertiaInterface::class));
        self::assertSame($gateway, $container->get(GatewayInterface::class));

        self::assertSame('/second-form', $inertia->back()->getHeaderLine('Location'));
        self::assertSame(409, $inertia->location('/next')->getStatusCode());
        $inertia->render('Example');

        self::assertSame($firstRequest, $renders[0][0]);
        self::assertSame('FirstComponent', $renders[0][1]->component);
        self::assertSame(['user' => 'first-user'], $renders[0][1]->shared);
        self::assertSame('/custom', $renders[0][1]->url);
        self::assertSame('first-version', $renders[0][1]->version);
        self::assertTrue($renders[0][1]->encryptHistory);
        self::assertSame('/first-view.php', $renders[0][2]);

        self::assertSame($secondRequest, $renders[1][0]);
        self::assertSame('Example', $renders[1][1]->component);
        self::assertSame([], $renders[1][1]->shared);
        self::assertSame('/second', $renders[1][1]->url);
        self::assertSame('', $renders[1][1]->version);
        self::assertFalse($renders[1][1]->encryptHistory);
        self::assertTrue($renders[1][1]->preserveBigIntegers);
        self::assertSame('/configured.php', $renders[1][2]);

        self::assertSame(Header::SET_COOKIE, $cookies[0][0]);
        self::assertStringContainsString('XSRF-TOKEN=first-token', $cookies[0][1]);
        self::assertSame(Header::SET_COOKIE, $cookies[1][0]);
        self::assertStringContainsString('XSRF-TOKEN=second-token', $cookies[1][1]);

        self::assertTrue($enabled->getValue($gateway));
        self::assertNull($configurator->getValue($gateway));
    }

    public function test_worker_resets_only_the_inertia_flash_adapter(): void
    {
        $params = require __DIR__ . '/../../config/params.php';
        $definitions = require __DIR__ . '/../../config/di-web.php';

        $data = [];
        $session = $this->createStub(YiiSessionInterface::class);
        $session->method('getId')->willReturn('same-session-id');
        $session->method('get')->willReturnCallback(static function (string $key, mixed $default = null) use (&$data): mixed {
            return $data[$key] ?? $default;
        });
        $session->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$data): void {
            $data[$key] = $value;
        });

        $container = new Container(ContainerConfig::create()->withDefinitions([
            FlashInterface::class => $definitions[FlashInterface::class],
            YiiFlashInterface::class => YiiFlash::class,
            YiiSessionInterface::class => $session,
        ]));

        $flash = $container->get(FlashInterface::class);
        self::assertInstanceOf(FlashInterface::class, $flash);
        $flash->set('message', 'saved');
        $flash->rememberPulled('inertia.flash', ['previous' => 'value']);
        $sessionData = $data;

        $resetter = $container->get(StateResetter::class);
        self::assertInstanceOf(StateResetter::class, $resetter);
        $resetter->reset();

        self::assertSame($flash, $container->get(FlashInterface::class));
        self::assertSame($sessionData, $data);
        self::assertSame([], $flash->pullRemembered('inertia.flash'));
    }
}
