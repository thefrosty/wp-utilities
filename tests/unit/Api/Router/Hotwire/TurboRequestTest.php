<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Api\Router\Hotwire;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUtilities\Api\Router\Hotwire\TurboRequest;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;

/**
 * Class TurboRequestTest
 * @package TheFrosty\WpUtilities\Tests\Api\Router\Hotwire
 */
#[CoversClass(TurboRequest::class)]
#[Group('api')]
class TurboRequestTest extends TestCase
{
    public function testAFrameRequest(): void
    {
        $request = new TurboRequest(Request::create('/my-plugin/', server: ['HTTP_TURBO_FRAME' => ' cart ']));

        $this->assertTrue($request->isFrameRequest());
        $this->assertSame('cart', $request->getFrameId());
        $this->assertFalse($request->acceptsStream());
    }

    public function testAStreamRequest(): void
    {
        $request = new TurboRequest(Request::create('/my-plugin/', 'POST', server: [
            'HTTP_ACCEPT' => 'text/vnd.turbo-stream.html, text/html, application/xhtml+xml',
        ]));

        $this->assertTrue($request->acceptsStream());
        $this->assertFalse($request->isFrameRequest());
        $this->assertNull($request->getFrameId());
    }

    public function testAPlainRequest(): void
    {
        $request = new TurboRequest(Request::create('/my-plugin/', server: ['HTTP_TURBO_FRAME' => '  ']));

        $this->assertFalse($request->isFrameRequest());
        $this->assertNull($request->getFrameId());
        $this->assertFalse($request->acceptsStream());
    }

    public function testFromGlobals(): void
    {
        $server = $_SERVER;
        $_SERVER['HTTP_TURBO_FRAME'] = 'cart';
        try {
            $this->assertSame('cart', TurboRequest::fromGlobals()->getFrameId());
        } finally {
            $_SERVER = $server;
        }
    }
}
