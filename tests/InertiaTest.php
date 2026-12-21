<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaYii\Tests;

use HttpSoft\Message\ResponseFactory as PsrResponseFactory;
use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\DevTools\RequestRecorderInterface;
use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\Response\ResponseFactoryInterface;
use MaskuLabs\InertiaPsr\Response\ResponseInterface;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use MaskuLabs\InertiaPsr\Service\PropsResolver\BroadcastPropsResolverInterface;
use MaskuLabs\InertiaPsr\Session\SessionInterface;
use MaskuLabs\InertiaPsr\Ssr\HttpGateway;
use MaskuLabs\InertiaYii\Inertia;
use MaskuLabs\InertiaYii\Session\Session;
use PHPUnit\Framework\TestCase;
use Yiisoft\Session\SessionInterface as YiiSessionInterface;

final class InertiaTest extends TestCase
{
    public function test_new_core_dependencies_and_options_are_forwarded(): void
    {
        $request = new ServerRequest(uri: '/dashboard');
        $response = $this->createStub(ResponseInterface::class);
        $responseFactory = $this->createMock(ResponseFactoryInterface::class);
        $responseFactory->expects($this->once())
            ->method('createResponse')
            ->with($request, $this->callback(static fn(Page $page): bool => $page->preserveBigIntegers), $this->isType('string'))
            ->willReturn($response);

        $gateway = $this->createMock(HttpGateway::class);
        $gateway->expects($this->once())->method('disable')->with(true);
        $gateway->expects($this->once())->method('configureRequestUsing')->with(null);

        $recorder = $this->createMock(RequestRecorderInterface::class);
        $recorder->expects($this->once())->method('pageRendering');

        $broadcastResolver = $this->createMock(BroadcastPropsResolverInterface::class);
        $broadcastResolver->expects($this->once())
            ->method('resolveBroadcastProps')
            ->with($request, ['status' => 'paid'])
            ->willReturn(['status' => 'resolved']);

        $inertia = new Inertia(
            request: $request,
            psrResponseFactory: new PsrResponseFactory(),
            responseFactory: $responseFactory,
            session: $this->createStub(SessionInterface::class),
            callableResolver: new CallableResolver(),
            flash: new Flash($this->createStub(FlashInterface::class)),
            gateway: $gateway,
            recorder: $recorder,
            preserveBigIntegers: true,
            broadcastPropsResolver: $broadcastResolver,
        );

        $inertia->disableSsr();
        $inertia->configureSsrRequestUsing();

        self::assertSame($response, $inertia->render('Dashboard'));
        self::assertSame(
            ['__inertia' => ['props' => ['status' => 'resolved']]],
            $inertia->broadcastProps(['status' => 'paid']),
        );
    }

    public function test_back_uses_previous_url_from_yii_session(): void
    {
        $url = 'https://app.example.com/orders?page=2';
        $yiiSession = $this->createMock(YiiSessionInterface::class);
        $yiiSession->expects(self::once())->method('get')->with('inertia.previous_url')->willReturn($url);

        $inertia = new Inertia(
            request: new ServerRequest(uri: 'https://app.example.com/orders/42'),
            psrResponseFactory: new PsrResponseFactory(),
            responseFactory: $this->createStub(ResponseFactoryInterface::class),
            session: new Session($yiiSession),
            callableResolver: new CallableResolver(),
            flash: new Flash($this->createStub(FlashInterface::class)),
        );

        $response = $inertia->back(303, fallback: '/');
        self::assertSame(303, $response->getStatusCode());
        self::assertSame($url, $response->getHeaderLine('Location'));
    }
}
