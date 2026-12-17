/**
 * Loads Turbo and applies the Drive setting from HotwireAssets (`wp_utilities/hotwire/drive`).
 * Turbo Frames and Streams always work; Drive (links and forms as fetches) is off unless turned on.
 * @see \TheFrosty\WpUtilities\Api\Router\Hotwire\HotwireAssets
 */
import * as Turbo from '@hotwired/turbo'

const MODULE_ID = '@thefrosty/wp-utilities/hotwire'

/**
 * Read the module's data, printed by WordPress from the `script_module_data_{id}` filter.
 * @returns {{drive?: boolean}}
 */
const readSettings = () => {
  const element = document.getElementById(`wp-script-module-data-${MODULE_ID}`)
  if (!element || !element.textContent) {
    return {}
  }

  try {
    return JSON.parse(element.textContent)
  } catch {
    return {}
  }
}

Turbo.config.drive.enabled = readSettings().drive === true
