<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\PostMeta\Fields;

use function array_key_exists;
use function esc_attr;
use function esc_html;
use function is_scalar;
use function selected;

/**
 * Class Select
 * A dropdown of options: saves the chosen option's value, and the field's default for anything that isn't an option.
 * @package TheFrosty\WpUtilities\PostMeta\Fields
 */
class Select extends AbstractField
{

    /**
     * The options, as value => label.
     * @var array<string, string>
     */
    protected array $options = [];

    /**
     * @return array<string, string>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * @param array<string, string> $options Value => label.
     */
    public function setOptions(array $options): void
    {
        $this->options = $options;
    }

    public function render(): void
    {
        $value = $this->value();
        $current = is_scalar($value) ? (string)$value : '';
        ?>
        <label>
            <span class="field-title"><?php echo esc_html($this->getLabel()); ?></span>
            <select name="<?php echo esc_attr($this->getId()); ?>">
                <?php foreach ($this->getOptions() as $option => $label) : ?>
                    <option value="<?php echo esc_attr((string)$option); ?>"
                        <?php selected($current, (string)$option); ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php
    }

    /**
     * Only an option's value is kept; anything else becomes the field's default.
     * @param mixed $value
     * @return string
     */
    public function sanitize(mixed $value): string
    {
        if (is_scalar($value) && array_key_exists((string)$value, $this->getOptions())) {
            return (string)$value;
        }

        $default = $this->getDefault();

        return is_scalar($default) ? (string)$default : '';
    }
}
