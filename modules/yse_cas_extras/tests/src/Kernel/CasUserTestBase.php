<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cas_extras\Kernel;

use Drupal\cas\CasPropertyBag;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\Tests\yse_userdata\Traits\DirectoryTestTrait;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;

/**
 * Provides a site with CAS, a directory and profiles.
 */
abstract class CasUserTestBase extends KernelTestBase {

  use DirectoryTestTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'cas',
    'cas_attributes',
    'externalauth',
    'field',
    'filter',
    'node',
    'system',
    'taxonomy',
    'text',
    'token',
    'user',
    'views',
    'views_bulk_operations',
    'yse_cas_extras',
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
    $this->installSchema('cas', ['cas_login_data']);
    $this->installConfig(['user', 'cas', 'cas_attributes', 'yse_userdata', 'yse_cas_extras']);
    $this->setUpProfiles();
    $this->setUpDirectory();
    $this->createRole([], 'professor');
    $this->config('cas.settings')
      ->set('user_accounts.auto_register', TRUE)
      ->set('user_accounts.email_hostname', 'example.com')
      ->save();
    $this->config('cas_attributes.settings')
      ->set('field.mappings', ['mail' => '[cas:attribute:email]'])
      ->set('field.overwrite', TRUE)
      ->set('role.sync_frequency', 2)
      ->set('role.mappings', [
        [
          'rid' => 'professor',
          'method' => 'exact_any',
          'attribute' => 'hasFacultyRole',
          'value' => 'Y',
          'negate' => FALSE,
          'remove_without_match' => TRUE,
        ],
      ])
      ->save();
    // The first user has all permissions.
    $this->createUser();
  }

  /**
   * Logs a user in, as CAS does after it has checked the ticket.
   */
  protected function logIn(string $netid): UserInterface {
    // Each login is a new request.
    $this->container->get('yse_userdata.manager')->release($netid);
    $this->container->get('yse_userdata.manager')->deleteCachedUserdata($netid);
    $this->container->get('cas.user_manager')->login(new CasPropertyBag($netid), 'ST-' . bin2hex(random_bytes(8)));
    return $this->loadUser($netid);
  }

  /**
   * Loads the user with a NetID.
   */
  protected function loadUser(string $netid): UserInterface {
    $this->container->get('entity_type.manager')->getStorage('user')->resetCache();
    return User::load($this->container->get('externalauth.authmap')->getUid($netid, 'cas'));
  }

  /**
   * Returns the directory data that is stored for a user.
   */
  protected function stored(UserInterface $user): array {
    $data = $this->container->get('user.data')->get('yse_userdata', $user->id());
    ksort($data);
    return $data;
  }

  /**
   * Sets when CAS Attributes maps fields.
   */
  protected function setSync(int $frequency): void {
    $this->config('cas_attributes.settings')->set('field.sync_frequency', $frequency)->save();
  }

}
