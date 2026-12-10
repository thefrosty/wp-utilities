<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\Tests\Api\Shortcode\Handler;

use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\Group;
use ReflectionMethod;
use TheFrosty\WpUtilities\Api\Shortcode\Handler\PaginationTrait;
use TheFrosty\WpUtilities\Tests\Plugin\Framework\TestCase;
use WP_Query;

/**
 * Class PaginationTraitTest
 * @package TheFrosty\WpUtilities\Tests\Api\Shortcode\Handler
 */
#[CoversTrait(PaginationTrait::class)]
#[Group('api')]
class PaginationTraitTest extends TestCase
{
    public function testPaginationRendersFoundationStyleMarkup(): void
    {
        $query = new WP_Query();
        $query->max_num_pages = 3;

        $html = $this->paginate($query);

        $this->assertStringStartsWith('<div class="pagination-centered">', $html);
        $this->assertStringContainsString("<ul class='pagination'>", $html);
        $this->assertStringContainsString('&raquo;', $html);
        $this->assertStringNotContainsString('page-numbers', $html);
    }

    public function testPaginationMarkupIsWellFormed(): void
    {
        $query = new WP_Query();
        $query->max_num_pages = 20;
        set_query_var('paged', 2);
        $html = $this->paginate($query);
        set_query_var('paged', 0);

        // The current page and the dots stay spans (not `javascript:` links), with matching closing tags.
        $this->assertMatchesRegularExpression(
            '#<li class="current"><span aria-current="page" class="current">2</span></li>#',
            $html
        );
        $this->assertStringContainsString('<li><span class="dots">&hellip;</span></li>', $html);
        $this->assertSame(substr_count($html, '<span'), substr_count($html, '</span>'));
        $this->assertSame(substr_count($html, '<a '), substr_count($html, '</a>'));
        $this->assertStringNotContainsString('javascript:', $html);

        // The page-numbers class is removed cleanly.
        $this->assertStringNotContainsString('page-numbers', $html);
        $this->assertStringNotContainsString('class=""', $html);
        $this->assertStringNotContainsString('class=" ', $html);
        $this->assertStringContainsString('<a class="prev"', $html);
        $this->assertStringContainsString('<a class="next"', $html);
    }

    public function testPaginationIsEmptyForASinglePage(): void
    {
        $query = new WP_Query();
        $query->max_num_pages = 1;

        $this->assertSame('', $this->paginate($query));
    }

    private function paginate(WP_Query $query): string
    {
        $host = new class {
            use PaginationTrait;
        };

        return (new ReflectionMethod($host, 'pagination'))->invoke($host, $query);
    }
}
