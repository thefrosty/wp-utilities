<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\PostMeta\Fields;

use TheFrosty\WpUtilities\Models\BaseModel;
use TheFrosty\WpUtilities\PostMeta\MetaManagerInterface;

/**
 * Class AbstractField
 * @package TheFrosty\WpUtilities\PostMeta\Fields
 */
abstract class AbstractField extends BaseModel implements Field, Render
{

    public MetaManagerInterface $manager;

    protected mixed $default = '';

    protected string $id;

    protected string $label = '';

    protected string $object_type = '';

    protected string $type = '';

    /**
     * The registered default: what's shown where nothing is stored yet, such as a taxonomy's Add form.
     * @return mixed
     */
    public function getDefault(): mixed
    {
        return $this->default;
    }

    public function setDefault(mixed $default): void
    {
        $this->default = $default;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function setId(string $id): void
    {
        $this->id = $id;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): void
    {
        $this->label = $label;
    }

    /**
     * The object type the meta is for ('post', 'term', …), as FieldsRegistrar::add() registers it.
     * @return string
     */
    public function getObjectType(): string
    {
        return $this->object_type;
    }

    public function setObjectType(string $object_type): void
    {
        $this->object_type = $object_type;
    }

    /**
     * The meta's data type ('string', 'boolean', …; see FieldsRegistrar::META_TYPES).
     * Before 4.8 this returned the object type, which the registrar's "type" arg then overwrote.
     * @return string
     */
    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function authorization(): bool
    {
        return $this->manager->authorization($this);
    }

    public function sanitize(mixed $value): mixed
    {
        return $value;
    }

    /**
     * The value to save when a submitted form leaves this field out: null keeps the stored value.
     * @return mixed
     */
    public function valueWhenMissing(): mixed
    {
        return null;
    }

    public function value(): mixed
    {
        return $this->manager->value($this->id);
    }

    public function save(): void
    {
        $this->manager->saveField($this);
    }
}
