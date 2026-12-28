<?php

declare(strict_types=1);

namespace Drupal\yse_userdata\Traits;

/**
 * Replaces placeholders in configuration with values from the secrets file.
 */
trait SecretsConfigOverridesTrait {

  /**
   * Gets a value from configuration, or from the secrets file.
   *
   * If a real value is stored for a config setting, and it is not HIDDEN, then
   * we might need it.
   *
   * @param string|null $settingset
   *   The settings collection we want the configfactory to look at.
   * @param string $key
   *   The key we check or set in this settings collection.
   *
   * @return string|null
   *   The value retrieved from settings store or secrets store.
   */
  public function substantiate($settingset, $key) {
    $preconfigured = $settingset ? \Drupal::configFactory()->getEditable($settingset)->get($key) : NULL;
    if ($value = $this->debunk($preconfigured)) {
      return $value;
    }
    $path = \Drupal::service('file_system')->realpath('private://secrets.json');
    $secrets = $path && is_file($path) ? json_decode((string) file_get_contents($path), TRUE) : NULL;
    return $secrets[$key] ?? NULL;
  }

  /**
   * Debunk - crossword answer to "expose as false".
   *
   * When using the 'HIDDEN' config value to be a placeholder for a secret
   * config value designed for override in settings.php or
   * ConfigFactoryOverrideInterface, if we find no secret we need to treat
   * 'HIDDEN' as false or null when we want to use a local alternative value.
   *
   * @param string|null $str
   *   The value we check for falsey and 'HIDDEN'.
   *
   * @return string|false
   *   The value retrieved from settings store or a false
   */
  public function debunk($str) {
    return empty($str) || $str === 'HIDDEN' ? FALSE : $str;
  }

}
