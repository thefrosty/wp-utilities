<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Api\Router\Hotwire;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesFunction;
use Symfony\Component\HttpFoundation\Response;
use TheFrosty\WpUtilities\Api\Router\Hotwire\TurboStream;
use TheFrosty\WpUtilities\Exceptions\TerminationException;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;

/**
 * Class TurboStreamTest
 * @package TheFrosty\WpUtilities\Tests\Api\Router\Hotwire
 */
#[CoversClass(TurboStream::class)]
#[UsesFunction('TheFrosty\WpUtilities\exitOrThrow')]
#[UsesFunction('TheFrosty\WpUtilities\isPhpunit')]
#[Group('api')]
class TurboStreamTest extends TestCase
{
    public const string HTML = '<span id="cart-count">3</span>';

    public function testActionsWithATemplate(): void
    {
        $streams = [
            TurboStream::after('cart', self::HTML),
            TurboStream::append('cart', self::HTML),
            TurboStream::before('cart', self::HTML),
            TurboStream::prepend('cart', self::HTML),
            TurboStream::replace('cart', self::HTML),
            TurboStream::update('cart', self::HTML),
        ];

        foreach ($streams as $stream) {
            $this->assertSame('cart', $stream->getTarget());
            $this->assertSame(self::HTML, $stream->getHtml());
            $this->assertFalse($stream->isMultiple());
            $this->assertSame(
                '<turbo-stream action="' . $stream->getAction() . '" target="cart"><template>' . self::HTML .
                '</template></turbo-stream>',
                $stream->render()
            );
        }
    }

    public function testRemoveAndRefreshHaveNoTemplate(): void
    {
        $this->assertSame('<turbo-stream action="remove" target="notice"></turbo-stream>', TurboStream::remove('notice')->render());
        $this->assertSame('<turbo-stream action="refresh"></turbo-stream>', TurboStream::refresh()->render());
    }

    public function testMultipleTargetsAndEscaping(): void
    {
        $stream = new TurboStream(TurboStream::ACTION_REMOVE, '.notice[data-x="1"]', multiple: true);

        $this->assertTrue($stream->isMultiple());
        $this->assertSame(
            '<turbo-stream action="remove" targets=".notice[data-x=&quot;1&quot;]"></turbo-stream>',
            $stream->render()
        );
    }

    public function testRenderAll(): void
    {
        $this->assertSame(
            TurboStream::remove('a')->render() . TurboStream::refresh()->render(),
            TurboStream::renderAll(TurboStream::remove('a'), TurboStream::refresh())
        );
        $this->assertSame('', TurboStream::renderAll());
    }

    public function testUnknownActionThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TurboStream('morph', 'cart');
    }

    public function testMissingTargetThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TurboStream(TurboStream::ACTION_REPLACE);
    }

    public function testToResponse(): void
    {
        $response = TurboStream::toResponse(TurboStream::remove('notice'), TurboStream::refresh());

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertSame(TurboStream::CONTENT_TYPE . '; charset=utf-8', $response->headers->get('Content-Type'));
        $this->assertSame(
            TurboStream::renderAll(TurboStream::remove('notice'), TurboStream::refresh()),
            $response->getContent()
        );
    }

    public function testSendPrintsTheStreamsAndExits(): void
    {
        $this->expectOutputString(TurboStream::remove('notice')->render());
        $this->expectException(TerminationException::class);
        TurboStream::send(TurboStream::remove('notice'));
    }
}
