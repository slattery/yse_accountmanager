<?php

/**
 * @file
 * Post update functions for YSE User data manager.
 */

declare(strict_types=1);

/**
 * Move the titles that were entered on the user form to the directory title.
 */
function yse_userdata_post_update_merge_titles(): void {
  $user_data = \Drupal::service('user.data');
  foreach ($user_data->get('yse_userdata', NULL, 'utitle') as $uid => $title) {
    if ($title !== NULL && $title !== '') {
      // At the next login, the directory would replace the title anyway.
      if ($user_data->get('yse_userdata', $uid, 'title') && _yse_userdata_title_is_synced((int) $uid)) {
        continue;
      }
      $user_data->set('yse_userdata', $uid, 'title', $title);
    }
    $user_data->delete('yse_userdata', $uid, 'utitle');
  }
}
