/**
 * The "Meta Key" / "Meta Value" filters on the posts list (`edit.php`).
 * Registered as the script module `@thefrosty/wp-utilities/restrict-manage-posts`.
 * Enhances both selects with Tom Select when it's loaded (`window.TomSelect`); they work as plain selects without it.
 */
import { isNumeric } from '@thefrosty/wp-utilities/functions'

const SELECTOR_META_KEY = 'select[name="_filter_meta_key"]'
const SELECTOR_META_VALUE = 'select[name="_filter_meta_value"]'
/** Row action links (see `ColumnsTrait::rowActionsHtml()`). */
const SELECTOR_FILTER_LINK = 'a[data-meta_key][data-meta_value]'
const SELECTOR_SUBMIT = '#post-query-submit'

/**
 * Set a select's value, through Tom Select when the select is enhanced.
 * @param {HTMLSelectElement} select
 * @param {string} value
 */
const setValue = (select, value) => {
  if (select.tomselect) {
    select.tomselect.setValue(value, true) // Silent: don't fire `change`.
  } else {
    select.value = value
  }
}

/**
 * Enhance a select with Tom Select, if it's loaded.
 * @param {HTMLSelectElement} select
 */
const enhance = (select) => {
  if (typeof window.TomSelect === 'function' && !select.tomselect) {
    // eslint-disable-next-line no-new
    new window.TomSelect(select, { allowEmptyOption: true, maxOptions: null })
  }
}

const init = () => {
  const metaKey = document.querySelector(SELECTOR_META_KEY)
  const metaValue = document.querySelector(SELECTOR_META_VALUE)
  if (!metaKey || !metaValue) {
    return
  }

  // Choosing a value selects its meta key: the value's optgroup label.
  metaValue.addEventListener('change', () => {
    const label = metaValue.selectedOptions[0]?.closest('optgroup')?.label
    if (label && metaKey.value !== label) {
      setValue(metaKey, label)
    }
  })

  // A row action link filters the list by its meta key & (numeric) value.
  document.addEventListener('click', (event) => {
    const link = event.target instanceof Element ? event.target.closest(SELECTOR_FILTER_LINK) : null
    if (!link || !isNumeric(link.dataset.meta_value)) {
      return
    }

    event.preventDefault()
    setValue(metaKey, link.dataset.meta_key)
    setValue(metaValue, link.dataset.meta_value)
    document.querySelector(SELECTOR_SUBMIT)?.click()
  })

  enhance(metaKey)
  enhance(metaValue)
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init)
} else {
  init()
}
