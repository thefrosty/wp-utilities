<?php

declare(strict_types=1);

/**
 * Foundation-style pagination markup from `paginate_links(['type' => 'list'])`.
 * - The list gets the `pagination` class and the current page's `<li>` gets `current`.
 * - The current page and the dots stay `<span>`s (they aren't links), and the `page-numbers` class is removed.
 * @var string|null $paginate_links
 */

// If paginate_links() returns "void" it will be null.
if (!isset($paginate_links)) {
    return;
}

$paginate_links = str_replace("<ul class='page-numbers'>", "<ul class='pagination'>", $paginate_links);
$paginate_links = str_replace(
    '<li><span aria-current="page"',
    '<li class="current"><span aria-current="page"',
    $paginate_links
);
// Remove the `page-numbers` class, and any class attribute it leaves empty.
$paginate_links = preg_replace_callback(
    '/\sclass=(["\'])([^"\']*)\1/',
    static function (array $matches): string {
        $classes = array_diff(preg_split('/\s+/', trim($matches[2])) ?: [], ['page-numbers', '']);

        return $classes === [] ? '' : sprintf(' class=%1$s%2$s%1$s', $matches[1], implode(' ', $classes));
    },
    $paginate_links
);

// Display the pagination if more than one page is found.
echo '<div class="pagination-centered">' . $paginate_links . '</div>'; // phpcs:ignore
