<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\WpAdmin\Dashboard;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesTrait;
use TheFrosty\WpUtilities\Api\Validation\ValidatorTrait;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use TheFrosty\WpUtilities\WpAdmin\Dashboard\Widget;

/**
 * Class WidgetTest
 * @package TheFrosty\WpUtilities\Tests\WpAdmin\Dashboard
 */
#[CoversClass(Widget::class)]
#[UsesTrait(ValidatorTrait::class)]
#[Group('wp-admin')]
class WidgetTest extends TestCase
{
    public function testPopulatesWidgetFieldsAndIgnoresAnUnknownType(): void
    {
        $widget = $this->silently(static fn(): Widget => new Widget([
            Widget::FEED_URL => 'https://example.com/feed',
            Widget::TYPE => 'nope',
            Widget::WIDGET_ID => 'example_widget',
            Widget::WIDGET_NAME => 'Example',
        ]))['result'];

        $this->assertSame('https://example.com/feed', $widget->getFeedUrl());
        $this->assertSame(Widget::TYPE_REST, $widget->getType());
        $this->assertSame('example_widget', $widget->getWidgetId());
        $this->assertSame('Example', $widget->getWidgetName());

        $rss = new Widget([
            Widget::FEED_URL => 'https://example.com/rss',
            Widget::TYPE => Widget::TYPE_RSS,
            Widget::WIDGET_ID => 'rss_widget',
            Widget::WIDGET_NAME => 'RSS',
        ]);
        $this->assertSame(Widget::TYPE_RSS, $rss->getType());
    }

    public function testTheTypeIsCaseInsensitive(): void
    {
        $result = $this->silently(static fn(): Widget => new Widget([
            Widget::FEED_URL => 'https://example.com/rss',
            Widget::TYPE => 'RSS',
            Widget::WIDGET_ID => 'rss_widget',
            Widget::WIDGET_NAME => 'RSS',
        ]));

        // "RSS" used to be stored as-is, so the view didn't match TYPE_RSS and rendered the REST template.
        $this->assertSame(Widget::TYPE_RSS, $result['result']->getType());
        $this->assertSame([], $result['notices'], 'Valid args are not reported.');
    }

    public function testInvalidArgsAreReported(): void
    {
        $result = $this->silently(static fn(): Widget => new Widget([
            Widget::FEED_URL => 'not a url',
            Widget::TYPE => 'atom',
            Widget::WIDGET_ID => '',
            Widget::WIDGET_NAME => 'Broken',
        ]));

        $this->assertCount(1, $result['notices']);
        [$function, $message] = $result['notices'][0];
        $this->assertSame(Widget::class . '::reportInvalidArgs', $function);
        $this->assertStringContainsString('feed_url must be a URL', $message);
        $this->assertStringContainsString('type must be in', $message);
        $this->assertStringContainsString('widget_id must not be empty', $message);
        // The widget is still built, with the default type.
        $this->assertSame(Widget::TYPE_REST, $result['result']->getType());
    }

    /**
     * Run `$callback`, collecting `_doing_it_wrong()` notices instead of triggering them.
     * @return array{result: mixed, notices: array<int, array{string, string}>}
     */
    private function silently(callable $callback): array
    {
        $notices = [];
        add_filter('doing_it_wrong_trigger_error', '__return_false');
        add_action('doing_it_wrong_run', static function (string $function, string $message) use (&$notices): void {
            $notices[] = [$function, $message];
        }, 10, 2);
        $result = $callback();
        remove_all_filters('doing_it_wrong_trigger_error');
        remove_all_actions('doing_it_wrong_run');

        return ['result' => $result, 'notices' => $notices];
    }
}
