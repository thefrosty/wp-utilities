<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\PostMeta;

/**
 * Enum MetaBoxContext
 * Where a meta box shows on the post editor screen (add_meta_box()'s `$context`).
 * @package TheFrosty\WpUtilities\PostMeta
 */
enum MetaBoxContext: string
{
    case ADVANCED = 'advanced';
    case NORMAL = 'normal';
    case SIDE = 'side';
}
