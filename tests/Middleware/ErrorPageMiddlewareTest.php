<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaYii\Tests\Middleware;

use HttpSoft\Message\Response;
use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\InertiaInterface;
use MaskuLabs\InertiaPsr\Response\Response as InertiaResponse;
use MaskuLabs\InertiaPsr\Response\ResponseInterface as InertiaResponseInterface;
use MaskuLabs\InertiaPsr\Response\StreamFactoryInterface;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolverInterface;
use MaskuLabs\InertiaPsr\Support\Header;
use MaskuLabs\InertiaYii\Middleware\ErrorPageMiddleware;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Yiisoft\ErrorHandler\Middleware\ErrorCatcher;
use Yiisoft\ErrorHandler\ThrowableResponseFactoryInterface;

#[CoversClass(ErrorPageMiddleware::class)]
final class ErrorPageMiddlewareTest extends TestCase
{
    private InertiaInterface&MockObject $inertia;
    private ThrowableResponseFactoryInterface&MockObject $throwableResponseFactory;
    private RequestHandlerInterface&MockObject $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inertia = $this->createMock(InertiaInterface::class);
        $this->throwableResponseFactory = $this->createMock(ThrowableResponseFactoryInterface::class);
        $this->handler = $this->createMock(RequestHandlerInterface::class);
    }

    #[DataProvider('errorStatuses')]
    public function test_renders_error_page_with_original_status(int $status, string $accept): void
    {
        $request = new ServerRequest(headers: $accept === '' ? [] : ['Accept' => $accept]);
        $original = new Response(statusCode: $status);

        $this->handler->expects(self::once())->method('handle')->with($request)->willReturn($original);
        $this->throwableResponseFactory->expects(self::never())->method('create');
        $this->inertia->expects(self::once())->method('render')->with('error', ['status' => $status])
            ->willReturn($this->createPage($request, ['status' => $status]));

        $response = $this->createMiddleware()->process($request, $this->handler);

        self::assertInstanceOf(InertiaResponseInterface::class, $response);
        self::assertSame($status, $response->getStatusCode());
        self::assertSame('error', $response->getPage()->component);
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    /** @return iterable<array{int, string}> */
    public static function errorStatuses(): iterable
    {
        yield [403, ''];
        yield [404, ''];
        yield [500, ''];
        yield [503, ''];
        yield 'weighted HTML' => [404, 'application/json;q=0.2, text/html;q=0.8'];
        yield 'XHTML' => [404, 'application/xhtml+xml;q=0.5'];
    }

    public function test_delegates_exceptions_to_yii_and_preserves_error_headers(): void
    {
        $request = new ServerRequest(headers: [
            Header::Inertia->value => 'true',
        ]);
        $exception = new RuntimeException('Sensitive exception details');
        $original = new Response(statusCode: 503, headers: [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Length' => '500',
            'Retry-After' => '120',
            'Set-Cookie' => 'session=example',
            'Vary' => 'Accept',
        ]);

        $this->handler->expects(self::once())->method('handle')->with($request)->willThrowException($exception);
        $this->throwableResponseFactory->expects(self::once())->method('create')->with($exception, $request)
            ->willReturn($original);
        $this->inertia->expects(self::once())->method('render')->with('error', ['status' => 503])
            ->willReturn($this->createPage($request, ['status' => 503]));

        $response = $this->createMiddleware()->process($request, $this->handler);

        self::assertInstanceOf(InertiaResponseInterface::class, $response);
        self::assertSame(503, $response->getStatusCode());
        self::assertSame('true', $response->getHeaderLine(Header::Inertia->value));
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertFalse($response->hasHeader('Content-Length'));
        self::assertSame('120', $response->getHeaderLine('Retry-After'));
        self::assertSame(['XSRF-TOKEN=example', 'session=example'], $response->getHeader('Set-Cookie'));
        self::assertSame('Accept', $response->getHeaderLine('Vary'));
    }

    #[DataProvider('ignoredResponses')]
    public function test_leaves_non_page_responses_unchanged(
        ServerRequestInterface $request,
        ResponseInterface $original,
    ): void {
        $this->handler->expects(self::once())->method('handle')->with($request)->willReturn($original);
        $this->throwableResponseFactory->expects(self::never())->method('create');
        $this->inertia->expects(self::never())->method('render');

        self::assertSame($original, $this->createMiddleware()->process($request, $this->handler));
    }

    /** @return iterable<array{ServerRequestInterface, ResponseInterface}> */
    public static function ignoredResponses(): iterable
    {
        yield 'non-error response' => [
            new ServerRequest(),
            new Response(statusCode: 200),
        ];
        yield 'unconfigured status' => [
            new ServerRequest(),
            new Response(statusCode: 422),
        ];
        yield 'API request' => [
            new ServerRequest(headers: ['Accept' => 'application/json']),
            new Response(statusCode: 404),
        ];
        yield 'JSON response' => [
            new ServerRequest(),
            new Response(statusCode: 500, headers: ['Content-Type' => 'application/problem+json']),
        ];
        yield 'HEAD request' => [
            new ServerRequest(method: 'HEAD'),
            new Response(statusCode: 404),
        ];
        yield 'HTML not acceptable' => [
            new ServerRequest(headers: ['Accept' => 'text/html;q=0, application/json']),
            new Response(statusCode: 404),
        ];
        yield 'invalid Accept quality' => [
            new ServerRequest(headers: ['Accept' => 'text/html;q=invalid']),
            new Response(statusCode: 404),
        ];
        yield 'existing Inertia header' => [
            new ServerRequest(),
            new Response(statusCode: 404, headers: [Header::Inertia->value => 'true']),
        ];
    }

    public function test_leaves_existing_inertia_page_unchanged(): void
    {
        $request = new ServerRequest();
        $original = $this->createPage($request, ['status' => 404])->withStatus(404);

        $this->handler->expects(self::once())->method('handle')->with($request)->willReturn($original);
        $this->throwableResponseFactory->expects(self::never())->method('create');
        $this->inertia->expects(self::never())->method('render');

        self::assertSame($original, $this->createMiddleware()->process($request, $this->handler));
    }

    public function test_custom_statuses_leave_unconfigured_exceptions_to_standard_yii_response(): void
    {
        $request = new ServerRequest();
        $exception = new RuntimeException();
        $original = new Response(statusCode: 500, headers: ['Content-Type' => 'text/html']);

        $this->handler->expects(self::once())->method('handle')->with($request)->willThrowException($exception);
        $this->throwableResponseFactory->expects(self::once())->method('create')->with($exception, $request)
            ->willReturn($original);
        $this->inertia->expects(self::never())->method('render');

        self::assertSame($original, $this->createMiddleware(statuses: [404])->process($request, $this->handler));
    }

    public function test_missing_component_disables_exception_handling(): void
    {
        $request = new ServerRequest();
        $exception = new RuntimeException();

        $this->handler->expects(self::once())->method('handle')->with($request)->willThrowException($exception);
        $this->throwableResponseFactory->expects(self::never())->method('create');
        $this->inertia->expects(self::never())->method('render');

        $this->expectExceptionObject($exception);
        $this->createMiddleware(component: null)->process($request, $this->handler);
    }

    /** @param list<int> $statuses */
    private function createMiddleware(
        ?string $component = 'error',
        array $statuses = [403, 404, 500, 503],
    ): ErrorPageMiddleware {
        return new ErrorPageMiddleware(
            new ErrorCatcher($this->throwableResponseFactory),
            $this->inertia,
            $component,
            $statuses,
        );
    }

    /** @param array<string, mixed> $props */
    private function createPage(ServerRequestInterface $request, array $props): InertiaResponseInterface
    {
        return new InertiaResponse(
            $request,
            new Response(headers: [
                Header::Inertia->value => 'true',
                'Content-Type' => 'application/json',
                'Set-Cookie' => 'XSRF-TOKEN=example',
            ]),
            $this->createStub(StreamFactoryInterface::class),
            $this->createStub(PageResolverInterface::class),
            new Flash($this->createStub(FlashInterface::class)),
            new Page('error', [], $props, '/', '', false, false),
            'app',
        );
    }
}
