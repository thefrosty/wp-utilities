<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\PostMeta;

/**
 * Enum MetaBoxPriority
 * A meta box's order within its context (add_meta_box()'s `$priority`).
 * @package TheFrosty\WpUtilities\PostMeta
 */
enum MetaBoxPriority: string
{
    case CORE = 'core';
    case DEFAULT = 'default';
    case HIGH = 'high';
    case LOW = 'low';
}
