<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaYii\Tests\Middleware;

use HttpSoft\Message\Response;
use HttpSoft\Message\ResponseFactory as PsrResponseFactory;
use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\Flash\Flash as CoreFlash;
use MaskuLabs\InertiaPsr\Middleware\Middleware;
use MaskuLabs\InertiaPsr\Response\ResponseFactory;
use MaskuLabs\InertiaPsr\Response\ResponseInterface;
use MaskuLabs\InertiaPsr\Response\StreamFactoryInterface;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolver;
use MaskuLabs\InertiaPsr\Service\FlashResolver\FlashResolver;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolver;
use MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolver;
use MaskuLabs\InertiaYii\Flash\Flash;
use MaskuLabs\InertiaYii\Inertia;
use MaskuLabs\InertiaYii\Session\Session;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\Session\Flash\Flash as YiiFlash;
use Yiisoft\Session\Session as YiiSession;
use Yiisoft\Session\SessionMiddleware;

#[CoversNothing]
final class SessionLifecycleTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_initial_page_body_does_not_reopen_the_session(): void
    {
        $yiiSession = new YiiSession([
            'save_path' => sys_get_temp_dir(),
            'cookie_secure' => 0,
        ]);

        try {
            // Simulate flash data saved by a previous request.
            $previousFlash = new CoreFlash(new Flash(new YiiFlash($yiiSession), $yiiSession));
            $previousFlash->flash('success', 'Saved successfully');

            $sessionId = $yiiSession->getId();
            self::assertNotNull($sessionId);
            $yiiSession->close();

            // A plain GET, without the X-Inertia header.
            $request = new ServerRequest();
            $request = $request->withCookieParams([$yiiSession->getName() => $sessionId]);

            $session = new Session($yiiSession);
            $flashAdapter = new Flash(new YiiFlash($yiiSession), $yiiSession);
            $flash = new CoreFlash($flashAdapter);
            $callableResolver = new CallableResolver();
            $psrResponseFactory = new PsrResponseFactory();

            $pageResolver = new PageResolver(
                new PropsResolver($callableResolver, new CustomPropResolver($callableResolver)),
                new FlashResolver($flash),
            );

            // The actual Inertia response resolves page data before invoking the
            // stream factory. Avoid unrelated view rendering and asset setup.
            $streamFactory = $this->createStub(StreamFactoryInterface::class);
            $streamFactory->method('createStream')->willReturn(new Response()->getBody());

            $responseFactory = new ResponseFactory(
                $psrResponseFactory,
                $streamFactory,
                $pageResolver,
                $flash,
            );

            $inertia = new Inertia(
                $request,
                $psrResponseFactory,
                $responseFactory,
                $session,
                $callableResolver,
                $flash,
            );

            $middleware = new Middleware($inertia, $psrResponseFactory, $flashAdapter, $session);

            $action = $this->createStub(RequestHandlerInterface::class);
            $action->method('handle')->willReturnCallback(
                static fn(ServerRequestInterface $request): PsrResponseInterface => $inertia->render('Example'),
            );

            // SessionMiddleware must wrap the Inertia middleware and the action.
            $handler = $this->createStub(RequestHandlerInterface::class);
            $handler->method('handle')->willReturnCallback(
                static fn(ServerRequestInterface $request): PsrResponseInterface => $middleware->process($request, $action),
            );

            $response = new SessionMiddleware($yiiSession)->process($request, $handler);

            self::assertInstanceOf(ResponseInterface::class, $response);
            self::assertFalse($yiiSession->isActive(), 'SessionMiddleware did not close the session.');

            // Simulate the emitter, after the middleware stack has returned.
            $response->getBody();

            self::assertSame(['success' => 'Saved successfully'], $response->getPageData()['flash'] ?? null);
            self::assertFalse($yiiSession->isActive(), 'Resolving the response body reopened the session.');
        } finally {
            // Remove the test session even when an assertion fails.
            if ($yiiSession->getId() !== null) {
                $yiiSession->open();
                $yiiSession->destroy();
            }
        }
    }
}
