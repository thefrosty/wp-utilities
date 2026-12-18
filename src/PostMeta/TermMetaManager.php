<?php

declare(strict_types=1);

namespace TheFrosty\WpUtilities\PostMeta;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestInterface;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use TheFrosty\WpUtilities\PostMeta\Fields\AbstractField;
use WP_Term;
use function array_key_exists;
use function current_user_can;
use function esc_attr;
use function esc_html;
use function get_term_meta;
use function is_string;
use function update_term_meta;
use function wp_nonce_field;
use function wp_verify_nonce;

/**
 * Class TermMetaManager
 * Renders fields on a taxonomy's Add and Edit term forms, and saves them when a term is created or edited.
 * @package TheFrosty\WpUtilities\PostMeta
 */
class TermMetaManager extends AbstractHookProvider implements HttpFoundationRequestInterface, MetaManagerInterface
{

    use HttpFoundationRequestTrait;

    /**
     * The capability each field needs, checked against the term and the meta key.
     */
    public const string CAPABILITY = 'edit_term_meta';

    public const string DEFAULT_TAXONOMY = 'category';

    public const string OBJECT_TYPE = 'term';

    protected int $term_id = 0;

    /**
     * TermMetaManager constructor.
     * @param string $id Unique ID, also the nonce's name and action.
     * @param string $title Shown as the field group's heading on the Edit form.
     * @param array<string, AbstractField> $fields Keyed by field ID.
     * @param string $taxonomy
     */
    public function __construct(
        protected string $id,
        protected string $title,
        protected array $fields = [],
        protected string $taxonomy = self::DEFAULT_TAXONOMY
    ) {
    }

    public function addHooks(): void
    {
        if (empty($this->fields)) {
            return;
        }

        foreach ($this->fields as $field) {
            $field->manager = $this;
        }

        // Plugins set the request for the providers they add; a manager created later (on init, say) sets its own.
        $this->setRequest();
        $this->addAction("{$this->taxonomy}_add_form_fields", [$this, 'renderAddForm']);
        $this->addAction("{$this->taxonomy}_edit_form_fields", [$this, 'renderEditForm']);
        $this->addAction("created_$this->taxonomy", [$this, 'save']);
        $this->addAction("edited_$this->taxonomy", [$this, 'save']);
    }

    /**
     * Relate a registered field ({@see FieldsRegistrar::add()} with the "term" object type) to these forms.
     * @param string $id
     */
    public function addField(string $id): void
    {
        $field = FieldsRegistrar::get($id, $this->taxonomy, self::OBJECT_TYPE);
        if (!$field || array_key_exists($id, $this->fields)) {
            return;
        }

        $field->manager = $this;
        $this->fields[$id] = $field;
    }

    public function authorization(AbstractField $field): bool
    {
        return current_user_can(self::CAPABILITY, $this->term_id, $field->getId());
    }

    public function saveField(AbstractField $field): void
    {
        if ($this->term_id === 0 || !$field->authorization()) {
            return;
        }

        // A field missing from the form keeps its stored value, unless it has a value for that (an unchecked box).
        $request = $this->getRequest()->request;
        if (!$request->has($field->getId())) {
            $value = $field->valueWhenMissing();
            if ($value !== null) {
                update_term_meta($this->term_id, $field->getId(), $value);
            }
            return;
        }

        update_term_meta($this->term_id, $field->getId(), $field->sanitize($request->get($field->getId())));
    }

    /**
     * The stored value, or the field's default on the Add form, where there's no term yet.
     * @param string $field_name
     * @return mixed
     */
    public function value(string $field_name): mixed
    {
        if ($this->term_id === 0) {
            return ($this->fields[$field_name] ?? null)?->getDefault() ?? '';
        }

        return get_term_meta($this->term_id, $field_name, true);
    }

    /**
     * The Add form: fields in a div, like core's.
     */
    protected function renderAddForm(): void
    {
        $this->term_id = 0;
        ?>
        <div class="form-field term-<?php echo esc_attr($this->id); ?>-wrap">
            <?php $this->renderFields(); ?>
        </div>
        <?php
    }

    /**
     * The Edit form: fields in a table row, like core's.
     * @param WP_Term $term
     */
    protected function renderEditForm(WP_Term $term): void
    {
        $this->term_id = $term->term_id;
        ?>
        <tr class="form-field term-<?php echo esc_attr($this->id); ?>-wrap">
            <th scope="row"><?php echo esc_html($this->title); ?></th>
            <td><?php $this->renderFields(); ?></td>
        </tr>
        <?php
    }

    /**
     * Save when our fields were submitted (protects against CSRF, and against Quick Edit, REST and
     * programmatic `wp_update_term()` calls that fire the hooks without our fields).
     * @param int $term_id
     */
    protected function save(int $term_id): void
    {
        $nonce = $this->getRequest()->request->all()[$this->id] ?? null;
        if (!is_string($nonce) || !wp_verify_nonce($nonce, $this->id)) {
            return;
        }

        $this->term_id = $term_id;
        foreach ($this->fields as $field) {
            $this->saveField($field);
        }
    }

    private function renderFields(): void
    {
        wp_nonce_field($this->id, $this->id);
        foreach ($this->fields as $field) {
            $field->render();
        }
    }
}
