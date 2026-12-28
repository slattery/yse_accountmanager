<?php

declare(strict_types=1);

namespace Drupal\yse_cas_extras\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Hook implementations for yse_cas_extras.
 */
class YseCasExtrasHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?string {
    if ($route_name !== 'help.page.yse_cas_extras') {
      return NULL;
    }
    $topic = fn (string $id): string => Url::fromRoute('help.help_topic', ['id' => $id])->toString();
    return '<h2>' . $this->t('About') . '</h2>'
      . '<p>' . $this->t('The YSE CAS Extras module adds data from the Yale directory to users who register or log in with CAS. See <a href=":accounts">Using directory data for CAS accounts</a> for details.', [
        ':accounts' => $topic('yse_cas_extras.accounts'),
      ]) . '</p>';
  }

}
