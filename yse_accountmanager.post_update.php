<?php

/**
 * @file
 * Post update functions for YSE Account Manager.
 */

declare(strict_types=1);

use Drupal\Core\Config\Entity\ConfigEntityUpdater;
use Drupal\system\Entity\Action;
use Drupal\views\ViewEntityInterface;

/**
 * Remove the Discourse actions from the bulk operations of views.
 */
function yse_accountmanager_post_update_1_discourse_views(array &$sandbox): void {
  if (!\Drupal::moduleHandler()->moduleExists('views')) {
    return;
  }
  $removed = ['yse_discourse_deleteuser_action', 'yse_discourse_syncsso_action'];
  \Drupal::classResolver(ConfigEntityUpdater::class)->update($sandbox, 'view', function (ViewEntityInterface $view) use ($removed): bool {
    $displays = $view->get('display');
    $changed = FALSE;
    foreach ($displays as &$display) {
      foreach ($display['display_options']['fields'] ?? [] as $id => $field) {
        // Views Bulk Operations stores arrays, the core bulk form stores IDs.
        $actions = $field['selected_actions'] ?? [];
        $kept = array_filter($actions, fn ($action): bool => !in_array(is_array($action) ? $action['action_id'] ?? '' : $action, $removed, TRUE));
        if (count($kept) < count($actions)) {
          $display['display_options']['fields'][$id]['selected_actions'] = array_values($kept);
          $changed = TRUE;
        }
      }
    }
    if ($changed) {
      $view->set('display', $displays);
    }
    return $changed;
  });
}

/**
 * Delete the Discourse actions.
 */
function yse_accountmanager_post_update_2_discourse_actions(): void {
  foreach (Action::loadMultiple(['yse_discourse_deleteuser_action', 'yse_discourse_syncsso_action']) as $action) {
    $action->delete();
  }
}
