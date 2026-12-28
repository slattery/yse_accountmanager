<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_userdata\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\system\Entity\Action;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\Tests\yse_userdata\Traits\DirectoryTestTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the action that copies data from the profile of a user.
 */
#[Group('yse_accountmanager')]
#[RunTestsInSeparateProcesses]
class RefreshActionTest extends KernelTestBase {

  use DirectoryTestTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'externalauth',
    'field',
    'filter',
    'node',
    'system',
    'taxonomy',
    'text',
    'user',
    'views',
    'views_bulk_operations',
    'yse_userdata',
  ];

  /**
   * Tests the action.
   */
  public function testAction(): void {
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installSchema('externalauth', ['authmap']);
    $this->installConfig(['yse_userdata']);
    $this->setUpProfiles();
    $this->setUpCurrentUser([], [], TRUE);

    $user = $this->createUser([], 'Ann <Smith>');
    $action = Action::load('yse_userdata_refresh_action');
    $run = function () use ($action, $user): array {
      $action->execute([$user]);
      $messages = array_merge(...array_values($this->container->get('messenger')->deleteAll()));
      return [
        array_map('strval', $messages),
        $this->container->get('user.data')->get('yse_userdata', $user->id()),
      ];
    };

    $this->assertSame([['Cannot find authmap entry for Ann &lt;Smith&gt;. Skipping.'], []], $run());

    $this->container->get('externalauth.authmap')->save($user, 'cas', 'as123');
    $this->assertSame([['Cannot find profile for Ann &lt;Smith&gt;. Skipping.'], []], $run());

    $profile = Node::create([
      'type' => 'yse_detail_profile',
      'title' => 'Ann',
      'status' => 0,
      'field_yse_netid' => 'as123',
      'field_yse_upi' => '10203040',
    ]);
    $profile->save();
    $this->assertSame([['Found unpublished profile for Ann &lt;Smith&gt;. Skipping.'], []], $run());

    $profile->setPublished()->save();
    $data = ['netid' => 'as123', 'upi' => '10203040'];
    [$messages, $stored] = $run();
    $this->assertSame(['Userdata store populated for Ann &lt;Smith&gt; 10203040. Success.'], $messages);
    $this->assertEquals($data, $stored);

    $profile->createDuplicate()->save();
    [$messages, $stored] = $run();
    $this->assertSame(['Found multiple profiles with netid as123 for Ann &lt;Smith&gt;. Skipping.'], $messages);
    $this->assertEquals($data, $stored);

    // Views Bulk Operations finds the action, too.
    $this->assertArrayHasKey('yse_userdata_refresh_action', $this->container->get('plugin.manager.views_bulk_operations_action')->getDefinitions());
    $this->assertTrue($action->getPlugin()->access($user));
    $this->assertFalse($action->getPlugin()->access($user, $this->createUser()));
  }

}
