<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaYii\Middleware;

use InvalidArgumentException;
use MaskuLabs\InertiaPsr\Helper\RequestHelper;
use MaskuLabs\InertiaPsr\InertiaInterface;
use MaskuLabs\InertiaPsr\Response\ResponseInterface as InertiaResponseInterface;
use MaskuLabs\InertiaPsr\Support\Header;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\ErrorHandler\Middleware\ErrorCatcher;
use Yiisoft\Http\Header as HttpHeader;
use Yiisoft\Http\HeaderValueHelper;
use Yiisoft\Http\Method;
use Yiisoft\Http\Status;

use function array_any;
use function explode;
use function in_array;
use function strtolower;
use function trim;

final readonly class ErrorPageMiddleware implements MiddlewareInterface
{
    /** @param list<int> $statuses */
    public function __construct(
        private ErrorCatcher $errorCatcher,
        private InertiaInterface $inertia,
        private ?string $component = null,
        private array $statuses = [
            Status::FORBIDDEN,
            Status::NOT_FOUND,
            Status::INTERNAL_SERVER_ERROR,
            Status::SERVICE_UNAVAILABLE,
        ],
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($this->component === null || !$this->isPageRequest($request)) {
            return $handler->handle($request);
        }

        $response = $this->errorCatcher->process($request, $handler);

        if (!$this->shouldRender($response)) {
            return $response;
        }

        $status = $response->getStatusCode();
        $page = $this->inertia->render($this->component, [
            'status' => $status,
        ])->withStatus($status);

        // A new representation must not inherit the original entity headers.
        foreach ([
            HttpHeader::RETRY_AFTER,
            HttpHeader::WWW_AUTHENTICATE,
            HttpHeader::ALLOW,
            HttpHeader::SET_COOKIE,
            HttpHeader::VARY,
        ] as $header) {
            $values = $response->getHeader($header);

            if ($values !== []) {
                $page = $page->withAddedHeader($header, $values);
            }
        }

        return $page->withHeader(HttpHeader::CACHE_CONTROL, 'no-store');
    }

    private function isPageRequest(ServerRequestInterface $request): bool
    {
        if ($request->getMethod() === Method::HEAD) {
            return false;
        }

        if (RequestHelper::isInertia($request)) {
            return true;
        }

        $accept = $request->getHeaderLine(HttpHeader::ACCEPT)
            |> trim(...);

        if ($accept === '' || $accept === '*/*') {
            return true;
        }

        try {
            $ranges = HeaderValueHelper::getSortedValueAndParameters($accept);

            return array_any(
                $ranges,
                static fn(array $range): bool => $range['q'] > 0.0
                    && in_array(trim($range[0]), ['text/html', 'application/xhtml+xml'], true),
            );
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    private function shouldRender(ResponseInterface $response): bool
    {
        if (
            $response instanceof InertiaResponseInterface
            || $response->hasHeader(Header::Inertia->value)
            || !in_array($response->getStatusCode(), $this->statuses, true)
        ) {
            return false;
        }

        $contentType = $response->getHeaderLine(HttpHeader::CONTENT_TYPE)
            |> (static fn(string $value): string => explode(';', $value, 2)[0])
            |> trim(...)
            |> strtolower(...);

        // Empty content types also cover status-only responses from fallback handlers.
        return in_array($contentType, ['', 'text/html', 'application/xhtml+xml'], true);
    }
}
