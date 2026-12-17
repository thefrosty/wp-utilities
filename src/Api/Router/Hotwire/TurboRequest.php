<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Api\Router\Hotwire;

use Symfony\Component\HttpFoundation\Request;
use function is_string;
use function str_contains;
use function trim;

/**
 * Class TurboRequest
 * Reads what Turbo (https://turbo.hotwired.dev/) asked for: a Turbo Frame's content (the `Turbo-Frame` header) or a
 * Turbo Stream response (the stream content type in `Accept`).
 * @package TheFrosty\WpUtilities\Api\Router\Hotwire
 */
readonly class TurboRequest
{

    /**
     * The header Turbo sends with the id of the frame a request is for.
     */
    public const string HEADER_FRAME = 'Turbo-Frame';

    /**
     * The header Turbo adds the stream content type to when a form submission can take a stream response.
     */
    public const string HEADER_ACCEPT = 'Accept';

    /**
     * TurboRequest constructor.
     * @param Request $request
     */
    public function __construct(private Request $request)
    {
    }

    /**
     * Create one from PHP's globals, for the current request.
     * @return self
     */
    public static function fromGlobals(): self
    {
        return new self(Request::createFromGlobals());
    }

    /**
     * Whether the request is for a Turbo Frame's content.
     * @return bool
     */
    public function isFrameRequest(): bool
    {
        return $this->getFrameId() !== null;
    }

    /**
     * Get the id of the Turbo Frame the request is for, or null.
     * @return string|null
     */
    public function getFrameId(): ?string
    {
        $frame = $this->request->headers->get(self::HEADER_FRAME);
        if (!is_string($frame)) {
            return null;
        }

        $frame = trim($frame);

        return $frame !== '' ? $frame : null;
    }

    /**
     * Whether the request accepts a Turbo Stream response.
     * @return bool
     */
    public function acceptsStream(): bool
    {
        return str_contains((string)$this->request->headers->get(self::HEADER_ACCEPT), TurboStream::CONTENT_TYPE);
    }
}
