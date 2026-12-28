<?php

declare(strict_types=1);

namespace Drupal\yse_userdata\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a plugin that looks up data about a user.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class YseUserdata extends Plugin {

  /**
   * Constructs a YseUserdata attribute.
   *
   * @param string $id
   *   The plugin ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $title
   *   The title of the plugin.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $help
   *   (optional) A description of the plugin.
   * @param class-string|null $deriver
   *   (optional) The deriver class.
   */
  public function __construct(
    public readonly string $id,
    public readonly TranslatableMarkup $title,
    public readonly ?TranslatableMarkup $help = NULL,
    public readonly ?string $deriver = NULL,
  ) {}

}
