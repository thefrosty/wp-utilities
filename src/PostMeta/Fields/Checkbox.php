<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\PostMeta\Fields;

use function checked;
use function esc_attr;
use function esc_html;
use function is_scalar;

/**
 * Class Checkbox
 * A single checkbox: saves its option value when checked, and an empty string when the form is submitted without it.
 * @package TheFrosty\WpUtilities\PostMeta\Fields
 */
class Checkbox extends AbstractField
{

    public const string DEFAULT_OPTION_VALUE = 'yes';
    public const string UNCHECKED = '';

    protected string $option_value = self::DEFAULT_OPTION_VALUE;

    public function getOptionValue(): string
    {
        return $this->option_value;
    }

    public function setOptionValue(string $option_value): void
    {
        $this->option_value = $option_value;
    }

    public function render(): void
    {
        $value = $this->value();
        ?>
        <label>
            <input type="checkbox" name="<?php echo esc_attr($this->getId()); ?>"
                   value="<?php echo esc_attr($this->getOptionValue()); ?>"
                <?php checked(is_scalar($value) ? (string)$value : self::UNCHECKED, $this->getOptionValue()); ?>>
            <?php echo esc_html($this->getLabel()); ?>
        </label>
        <?php
    }

    /**
     * Only the option value counts as checked.
     * @param mixed $value
     * @return string
     */
    public function sanitize(mixed $value): string
    {
        if (!is_scalar($value) || (string)$value !== $this->getOptionValue()) {
            return self::UNCHECKED;
        }

        return $this->getOptionValue();
    }

    /**
     * Browsers leave an unchecked box out of the form, so a submitted form without it means unchecked.
     * @return string
     */
    public function valueWhenMissing(): string
    {
        return self::UNCHECKED;
    }
}
