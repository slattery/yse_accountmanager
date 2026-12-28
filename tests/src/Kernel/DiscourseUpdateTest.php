<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_accountmanager\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\system\Entity\Action;
use Drupal\views\Entity\View;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests removing the configuration of the former Discourse support.
 */
#[Group('yse_accountmanager')]
#[RunTestsInSeparateProcesses]
class DiscourseUpdateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'externalauth',
    'field',
    'filter',
    'migrate',
    'node',
    'system',
    'taxonomy',
    'text',
    'user',
    'views',
    'views_bulk_operations',
    'yse_accountmanager',
    'yse_userdata',
  ];

  /**
   * Tests the updates.
   */
  public function testUpdate(): void {
    $this->installEntitySchema('user');
    $this->installConfig(['yse_userdata']);
    $actions = ['yse_discourse_deleteuser_action', 'yse_discourse_syncsso_action'];
    foreach ($actions as $id) {
      // The plugins, and so the schema of the actions, don't exist anymore.
      $this->container->get('config.storage')->write("system.action.$id", [
        'langcode' => 'en',
        'status' => TRUE,
        'dependencies' => ['module' => ['yse_accountmanager']],
        'id' => $id,
        'label' => 'YSE Users',
        'type' => 'user',
        'plugin' => $id,
        'configuration' => [],
      ]);
    }

    $field = [
      'table' => 'users',
      'entity_type' => 'user',
      'field' => 'views_bulk_operations_bulk_form',
      'plugin_id' => 'views_bulk_operations_bulk_form',
    ];
    $core_field = [
      'table' => 'users',
      'entity_type' => 'user',
      'field' => 'user_bulk_form',
      'plugin_id' => 'user_bulk_form',
      'include_exclude' => 'include',
    ];
    $kept = [
      'action_id' => 'yse_userdata_refresh_action',
      'preconfiguration' => ['add_confirmation' => TRUE],
    ];
    $view = fn (string $id, array $fields): int => View::create([
      'id' => $id,
      'label' => $id,
      'base_table' => 'users_field_data',
      'display' => [
        'default' => [
          'id' => 'default',
          'display_plugin' => 'default',
          'display_title' => 'Master',
          'position' => 0,
          'display_options' => ['fields' => $fields],
        ],
        'page_1' => [
          'id' => 'page_1',
          'display_plugin' => 'page',
          'display_title' => 'Page',
          'position' => 1,
          'display_options' => ['path' => $id],
        ],
      ],
    ])->save();
    $view('people', [
      'vbo' => $field + [
        'id' => 'vbo',
        'selected_actions' => [['action_id' => $actions[0]], $kept, ['action_id' => $actions[1]]],
      ],
      'core' => $core_field + [
        'id' => 'core',
        'selected_actions' => [$actions[1], 'yse_userdata_refresh_action'],
      ],
    ]);
    $view('other', [
      'name' => [
        'id' => 'name',
        'table' => 'users_field_data',
        'field' => 'name',
        'plugin_id' => 'field',
        'entity_type' => 'user',
        'entity_field' => 'name',
      ],
    ]);
    $other = $this->config('views.view.other')->getRawData();

    require_once __DIR__ . '/../../../yse_accountmanager.post_update.php';
    $functions = array_filter(get_defined_functions()['user'], fn (string $name): bool => str_starts_with($name, 'yse_accountmanager_post_update_'));
    // Drupal runs updates in this order.
    sort($functions);
    foreach ($functions as $function) {
      $sandbox = [];
      do {
        $function($sandbox);
      } while (($sandbox['#finished'] ?? 1) < 1);
    }

    $fields = View::load('people')->getDisplay('default')['display_options']['fields'];
    $this->assertSame([$kept], $fields['vbo']['selected_actions']);
    $this->assertSame(['yse_userdata_refresh_action'], $fields['core']['selected_actions']);
    $this->assertSame($other, $this->config('views.view.other')->getRawData());
    $this->assertSame(['yse_userdata_refresh_action'], array_keys(Action::loadMultiple()));
    $this->assertCount(2, View::loadMultiple());
  }

}
