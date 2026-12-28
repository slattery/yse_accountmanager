<?php

declare(strict_types=1);

namespace Drupal\yse_userdata\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Hook implementations for yse_userdata.
 */
class YseUserdataHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?string {
    if ($route_name !== 'help.page.yse_userdata') {
      return NULL;
    }
    $topic = fn (string $id): string => Url::fromRoute('help.help_topic', ['id' => $id])->toString();
    return '<h2>' . $this->t('About') . '</h2>'
      . '<p>' . $this->t('The YSE User data manager module looks users up in the Yale directory. It stores the NetID, UPI and title of a user outside of the fields of the account. See <a href=":attributes">Directory data of users</a> for details.', [
        ':attributes' => $topic('yse_userdata.attributes'),
      ]) . '</p>';
  }

}
