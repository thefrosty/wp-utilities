<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\PostMeta\Fields;

use function array_key_exists;
use function esc_attr;
use function esc_html;
use function is_array;
use function is_scalar;
use function printf;
use function selected;

/**
 * Class Select
 * A dropdown of options, optionally grouped: saves the chosen option's value, and the field's default for anything
 * that isn't an option.
 * @package TheFrosty\WpUtilities\PostMeta\Fields
 */
class Select extends AbstractField
{

    /**
     * The options, as value => label. An array in place of a label is an `<optgroup>`: its key is the group's label,
     * and it holds that group's options, as value => label.
     * @var array<string, string|array<string, string>>
     */
    protected array $options = [];

    /**
     * @return array<string, string|array<string, string>>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * @param array<string, string|array<string, string>> $options Value => label, or group label => options.
     */
    public function setOptions(array $options): void
    {
        $this->options = $options;
    }

    /**
     * Every option, groups flattened, as value => label.
     * @return array<string, string>
     */
    public function getChoices(): array
    {
        $choices = [];
        foreach ($this->getOptions() as $option => $label) {
            if (is_array($label)) {
                $choices += $label;
                continue;
            }
            $choices[(string)$option] = $label;
        }

        return $choices;
    }

    public function render(): void
    {
        $value = $this->value();
        $current = is_scalar($value) ? (string)$value : '';
        ?>
        <label>
            <span class="field-title"><?php echo esc_html($this->getLabel()); ?></span>
            <select name="<?php echo esc_attr($this->getId()); ?>">
                <?php
                foreach ($this->getOptions() as $option => $label) {
                    if (!is_array($label)) {
                        $this->renderOption((string)$option, (string)$label, $current);
                        continue;
                    }
                    printf('<optgroup label="%s">', esc_attr((string)$option));
                    foreach ($label as $group_option => $group_label) {
                        $this->renderOption((string)$group_option, (string)$group_label, $current);
                    }
                    echo '</optgroup>';
                }
                ?>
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
        if (is_scalar($value) && array_key_exists((string)$value, $this->getChoices())) {
            return (string)$value;
        }

        $default = $this->getDefault();

        return is_scalar($default) ? (string)$default : '';
    }

    private function renderOption(string $value, string $label, string $current): void
    {
        printf(
            '<option value="%1$s"%2$s>%3$s</option>',
            esc_attr($value),
            selected($current, $value, false),
            esc_html($label)
        );
    }
}
