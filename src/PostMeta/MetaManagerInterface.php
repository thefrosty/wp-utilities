<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\PostMeta;

use TheFrosty\WpUtilities\PostMeta\Fields\AbstractField;

/**
 * Interface MetaManagerInterface
 * What a field needs from the manager that renders and saves it, for any object type (posts, terms).
 * @package TheFrosty\WpUtilities\PostMeta
 */
interface MetaManagerInterface
{

    /**
     * Whether the current user may edit the field's meta.
     * @param AbstractField $field
     * @return bool
     */
    public function authorization(AbstractField $field): bool;

    /**
     * Save the field's submitted value.
     * @param AbstractField $field
     */
    public function saveField(AbstractField $field): void;

    /**
     * The stored value of a meta key for the current object.
     * @param string $field_name
     * @return mixed
     */
    public function value(string $field_name): mixed;
}
