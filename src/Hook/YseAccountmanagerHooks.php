<?php

declare(strict_types=1);

namespace Drupal\yse_accountmanager\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Hook implementations for yse_accountmanager.
 */
class YseAccountmanagerHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?string {
    if ($route_name !== 'help.page.yse_accountmanager') {
      return NULL;
    }
    $topic = fn (string $id): string => Url::fromRoute('help.help_topic', ['id' => $id])->toString();
    return '<h2>' . $this->t('About') . '</h2>'
      . '<p>' . $this->t('The YSE Account Manager module adds CAS accounts and profiles to users that are created by a migration. See <a href=":migration">Importing users with CAS accounts and profiles</a> for details.', [
        ':migration' => $topic('yse_accountmanager.migration'),
      ]) . '</p>';
  }

}
