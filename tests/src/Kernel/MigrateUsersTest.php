<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_accountmanager\Kernel;

use Drupal\Tests\migrate\Kernel\MigrateTestBase;
use Drupal\Tests\yse_userdata\Traits\DirectoryTestTrait;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests adding CAS accounts and profiles to migrated users.
 */
#[Group('yse_accountmanager')]
#[RunTestsInSeparateProcesses]
class MigrateUsersTest extends MigrateTestBase {

  use DirectoryTestTrait;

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
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->installSchema('externalauth', ['authmap']);
    $this->installConfig(['user', 'yse_userdata', 'yse_accountmanager']);
    $this->setUpProfiles();
    Role::create(['id' => 'student', 'label' => 'Student'])->save();
  }

  /**
   * Migrates two users.
   */
  protected function migrateUsers(string $id, array $options): void {
    $rows = [
      [
        'netid' => 'as123',
        'upi' => '10203040',
        'email' => 'ann@example.com',
        'firstname' => 'Ann',
        'lastname' => 'Smith',
        'degree' => 'PhD',
        'expgraddate' => '5/20/2027',
      ],
      [
        'netid' => 'bj45',
        'upi' => '50607080',
        'email' => 'bob@example.com',
        'firstname' => 'Bob',
        'lastname' => 'Jones',
        'degree' => 'Other',
        'expgraddate' => '',
      ],
    ];
    $this->executeMigration($this->container->get('plugin.manager.migration')->createStubMigration([
      'id' => $id,
      'source' => [
        'plugin' => 'embedded_data',
        'data_rows' => $rows,
        'ids' => ['netid' => ['type' => 'string']],
        'constants' => ['role' => 'student'],
      ] + $options,
      'process' => [
        'name' => ['plugin' => 'concat', 'source' => ['firstname', 'lastname'], 'delimiter' => ' '],
        'mail' => 'email',
        'roles/0' => 'constants/role',
      ],
      'destination' => ['plugin' => 'entity:user'],
    ]));
  }

  /**
   * Returns the user ID for a NetID in the authmap table.
   */
  protected function uid(string $netid): int {
    return (int) $this->container->get('externalauth.authmap')->getUid($netid, 'cas');
  }

  /**
   * Tests a migration with both options.
   */
  public function testMigration(): void {
    $this->migrateUsers('both', ['add_cas' => TRUE, 'add_profiles' => TRUE]);
    $uid = $this->uid('as123');
    $this->assertGreaterThan(0, $uid);
    $this->assertEquals(['netid' => 'as123', 'upi' => '10203040'], $this->container->get('user.data')->get('yse_userdata', $uid));
    $this->assertSame([
      [
        'title' => 'Ann Smith',
        'uid' => $uid,
        'published' => TRUE,
        'type' => 'Student',
        'degree' => 'PhD',
        'yse_netid' => 'as123',
        'yse_upi' => '10203040',
        'yse_alias_shortcut' => 'ann-smith',
        'student_year_integer' => '2027',
      ],
      [
        'title' => 'Bob Jones',
        'uid' => $this->uid('bj45'),
        'published' => TRUE,
        'type' => 'Student',
        'yse_netid' => 'bj45',
        'yse_upi' => '50607080',
        'yse_alias_shortcut' => 'bob-jones',
      ],
    ], $this->profiles());
  }

  /**
   * Tests migrations with one option or none.
   */
  public function testOptions(): void {
    $this->migrateUsers('none', []);
    $this->assertSame(0, $this->uid('as123'));
    $this->assertSame([], $this->container->get('user.data')->get('yse_userdata', NULL, 'netid'));

    // The options also work alone.
    $this->container->get('entity_type.manager')->getStorage('user')->delete(
      $this->container->get('entity_type.manager')->getStorage('user')->loadMultiple()
    );
    $this->migrateUsers('profiles', ['add_profiles' => TRUE]);
    $this->assertSame(0, $this->uid('as123'));
    $this->assertCount(2, $this->profiles());
  }

}
