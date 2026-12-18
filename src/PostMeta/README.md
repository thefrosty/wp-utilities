# Post & term meta

`TheFrosty\WpUtilities\PostMeta` registers meta keys with WordPress' own `register_meta()`, and renders and saves them
as fields: in a meta box on the post editor (`PostMetaManager`), or on a taxonomy's Add and Edit term forms
(`TermMetaManager`). There's no JavaScript or CSS to load, and the values are ordinary meta, read with
`get_post_meta()` and `get_term_meta()`.

## Quick start

### A checkbox in the post editor's sidebar

```php
namespace MyPlugin\Meta;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use TheFrosty\WpUtilities\PostMeta\Fields\Checkbox;
use TheFrosty\WpUtilities\PostMeta\FieldsRegistrar;
use TheFrosty\WpUtilities\PostMeta\MetaBoxContext;
use TheFrosty\WpUtilities\PostMeta\MetaBoxPriority;
use TheFrosty\WpUtilities\PostMeta\PostMetaManager;

class Featured extends AbstractHookProvider
{
    public const string BOX_ID = 'my_plugin_featured';
    public const string META_KEY = '_my_plugin_featured';
    public const string POST_TYPE = 'post';

    public function addHooks(): void
    {
        $this->addAction('init', [$this, 'register']);
    }

    protected function register(): void
    {
        FieldsRegistrar::add([
            'default' => Checkbox::UNCHECKED,
            'field' => Checkbox::class,
            'id' => self::META_KEY,
            'label' => 'Feature this post',
            'show_in_rest' => true,
            'single' => true,
        ], self::POST_TYPE);

        $manager = new PostMetaManager(
            self::BOX_ID,
            'Featured',
            [],
            self::POST_TYPE,
            MetaBoxContext::SIDE,
            MetaBoxPriority::LOW
        );
        $manager->addField(self::META_KEY, self::POST_TYPE);
        $manager->addHooks();
    }
}
```

```php
PluginFactory::create('my-plugin')
    ->add(new \MyPlugin\Meta\Featured())
    ->initialize();

// Checked boxes store their option value ("yes" by default), unchecked ones an empty string.
$featured = get_post_meta($post_id, Featured::META_KEY, true) === Checkbox::DEFAULT_OPTION_VALUE;
```

### A checkbox on the category forms

The same steps, with the `term` object type and a `TermMetaManager`:

```php
namespace MyPlugin\Meta;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use TheFrosty\WpUtilities\PostMeta\Fields\Checkbox;
use TheFrosty\WpUtilities\PostMeta\FieldsRegistrar;
use TheFrosty\WpUtilities\PostMeta\TermMetaManager;

class Spotlight extends AbstractHookProvider
{
    public const string BOX_ID = 'my_plugin_spotlight';
    public const string META_KEY = '_my_plugin_spotlight';
    public const string TAXONOMY = 'category';

    public function addHooks(): void
    {
        $this->addAction('init', [$this, 'register']);
    }

    protected function register(): void
    {
        FieldsRegistrar::add([
            'field' => Checkbox::class,
            'id' => self::META_KEY,
            'label' => 'Spotlight this category',
            'single' => true,
        ], self::TAXONOMY, TermMetaManager::OBJECT_TYPE);

        $manager = new TermMetaManager(self::BOX_ID, 'Spotlight', [], self::TAXONOMY);
        $manager->addField(self::META_KEY);
        $manager->addHooks();
    }
}
```

The Add form shows the fields in a `div.form-field`, and the Edit form in a table row headed by the manager's title,
as core's own fields are. Both examples are registered and checked by `tests/unit/Docs/PostMetaReadmeTest.php`.

## How it fits together

| Piece | Purpose |
|---|---|
| `FieldsRegistrar::add($args, $type, $object_type = 'post')` | Registers the meta key with `register_meta()` for the post type or taxonomy `$type`, and keeps a field instance for it. Validates the args, and throws `ValidationException` when they're wrong. |
| `PostMetaManager($id, $title, $fields, $post_type, $context, $priority)` | Adds a meta box and saves its fields on `save_post_{$post_type}`. `$context` is a `MetaBoxContext` (default `ADVANCED`) and `$priority` a `MetaBoxPriority` (default `DEFAULT`): `add_meta_box()`'s own values. |
| `TermMetaManager($id, $title, $fields, $taxonomy)` | Renders fields on `{$taxonomy}_add_form_fields` and `{$taxonomy}_edit_form_fields`, and saves them on `created_{$taxonomy}` and `edited_{$taxonomy}`. |
| `addField($id, …)` | Picks up a field registered with `FieldsRegistrar::add()`. Fields can also be passed to the constructor, keyed by ID. A `PostMetaManager` with `null` fields takes every field registered for its post type. |

The managers read the submitted form from a Symfony `Request`, which `addHooks()` creates when the plugin hasn't set
one.

Register on `init` (or earlier): the meta has to exist before WordPress reads it, and the managers' hooks fire later
in the admin.

### Field args

Everything `register_meta()` takes, plus:

| Arg | Default | |
|---|---|---|
| `id` | (required) | The meta key, and the field's `name` attribute. Start it with `_` to keep it out of the Custom Fields box. |
| `field` | `Fields\Text::class` | The field class. |
| `label` | `''` | Shown next to the field. |
| `type` | `FieldsRegistrar::DEFAULT_META_TYPE` (`'string'`) | One of `FieldsRegistrar::META_TYPES`. |
| `single` | `false` | Use `true` for one value per object. |
| `default` | `''` | What `get_post_meta()` / `get_term_meta()` return before a value is saved (needs `single`), and what a taxonomy's Add form shows. |
| `sanitize_callback` | `FieldsRegistrar::DEFAULT_SANITIZE_CALLBACK` (`'sanitize_text_field'`) | Runs on every write, including REST. |
| `auth_callback` | The object's capability, for `_` keys | Who may edit the meta. A key starting with `_` is protected: WordPress denies every edit of it without an `auth_callback`, so one is added that checks the object's own capability (`FieldsRegistrar::AUTH_CAPABILITIES`: `edit_post`, `edit_term`, `edit_comment` or `edit_user`). Other keys keep WordPress's default, where the object's edit capability decides. |
| `show_in_rest` | `false` | Expose the meta in the REST API. |
| `option_value` | `'yes'` | `Checkbox` only: the value saved when it's checked. |
| `options` | `[]` | `Select` only: the options, as `value => label`. An array in place of a label is an `<optgroup>`: `'Group label' => ['value' => 'label', …]`. Give a `default` that's one of the options. `getChoices()` lists them all, groups flattened. |

## Fields

| Field | Renders | Saves |
|---|---|---|
| `Fields\Text` | `<input type="text">` | The value through `sanitize_text_field()`. |
| `Fields\Checkbox` | `<input type="checkbox">` | Its option value when checked, `Checkbox::UNCHECKED` (`''`) when not. |
| `Fields\Select` | `<select>` of its `options`, with `<optgroup>`s | The chosen option's value. Anything that isn't an option saves the field's `default`. |

## Saving

- **Only from the form:** a manager saves only when its nonce (named and keyed by its `$id`) was submitted, so Quick
  Edit, REST and `wp_update_post()` / `wp_update_term()` calls leave the fields alone.
- **Per field:** each field is saved only when `authorization()` passes: the manager's `CAPABILITY` (`edit_post_meta`
  or `edit_term_meta`) for the
  key, which runs its `auth_callback`.
- **Missing fields:** a field left out of the submitted form keeps its stored value, unless it has a value for that.
  Browsers don't send unchecked boxes, so `Checkbox` saves `''`.

## Adding a field type

Extend `Fields\AbstractField` and implement `render()`. Override `sanitize()` to clean the submitted value, and
`valueWhenMissing()` when a missing value means something (it returns `null`, keep the stored value, by default).

```php
use TheFrosty\WpUtilities\PostMeta\Fields\AbstractField;

class Textarea extends AbstractField
{
    public function render(): void
    {
        printf(
            '<label><span class="field-title">%1$s</span><textarea name="%2$s">%3$s</textarea></label>',
            esc_html($this->getLabel()),
            esc_attr($this->getId()),
            esc_textarea((string)$this->value())
        );
    }

    public function sanitize(mixed $value): string
    {
        return is_scalar($value) ? sanitize_textarea_field((string)$value) : '';
    }
}
```

`$this->value()` reads the stored value through the field's manager, so the same class works on posts and terms.
