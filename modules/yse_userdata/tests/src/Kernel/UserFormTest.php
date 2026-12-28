<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_userdata\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\user\AccountSettingsForm;
use Drupal\user\Entity\Role;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the directory attributes on the user form.
 */
#[Group('yse_accountmanager')]
#[RunTestsInSeparateProcesses]
class UserFormTest extends KernelTestBase {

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
    $this->installConfig(['system', 'user', 'cas', 'cas_attributes', 'yse_userdata', 'yse_cas_extras']);
    $this->config('yse_userdata.settings')->set('enable_directory_lookups', TRUE)->save();
    Role::create(['id' => 'administrator', 'label' => 'Administrator', 'is_admin' => TRUE])->save();
  }

  /**
   * Builds the directory attributes of the form.
   */
  protected function build(UserInterface $user): ?array {
    $form = $this->container->get('entity.form_builder')->getForm($user);
    return $form['directory_lookups'] ?? NULL;
  }

  /**
   * Submits the form.
   */
  protected function submit(UserInterface $user, array $values): void {
    $form_object = $this->container->get('entity_type.manager')->getFormObject('user', 'default')->setEntity($user);
    $form_state = (new FormState())->setValues($values + [
      'mail' => $user->getEmail(),
      'name' => $user->getAccountName(),
      'op' => 'Save',
    ]);
    $this->container->get('form_builder')->submitForm($form_object, $form_state);
    $this->assertSame([], $form_state->getErrors());
  }

  /**
   * Sets when CAS Attributes maps fields.
   */
  protected function setSync(int $frequency): void {
    $this->config('cas_attributes.settings')->set('field.sync_frequency', $frequency)->save();
  }

  /**
   * Tests who can see and change the attributes.
   */
  public function testForm(): void {
    $admin = $this->createUser(values: ['roles' => ['administrator']]);
    $user = $this->createUser();
    $data = $this->container->get('user.data');
    $data->set('yse_userdata', $user->id(), 'title', 'Professor');
    $this->container->get('externalauth.authmap')->save($user, 'cas', 'as123');

    // Users see their own data, but can't change it.
    $this->setCurrentUser($user);
    $elements = $this->build($user);
    $this->assertSame('Professor', $elements['title']['#default_value']);
    $this->assertTrue($elements['title']['#disabled']);
    $this->assertTrue($elements['upi']['#disabled']);
    $this->submit($user, ['upi' => '666', 'yse_userdata_title' => 'King']);
    $this->assertSame('Professor', $data->get('yse_userdata', $user->id(), 'title'));
    $this->assertEmpty($data->get('yse_userdata', $user->id(), 'upi'));

    // Administrators can, unless the directory replaces the title.
    $this->setCurrentUser($admin);
    foreach ([0, 1] as $frequency) {
      $this->setSync($frequency);
      $this->assertFalse($this->build($user)['title']['#disabled']);
      $this->submit($user, ['upi' => '10203040', 'yse_userdata_title' => "Dean $frequency"]);
      $this->assertSame("Dean $frequency", $data->get('yse_userdata', $user->id(), 'title'));
      $this->assertSame('10203040', $data->get('yse_userdata', $user->id(), 'upi'));
    }
    $this->setSync(2);
    $elements = $this->build($user);
    $this->assertTrue($elements['title']['#disabled']);
    $this->assertStringContainsString('updated each time', (string) $elements['title']['#description']);
    $this->assertFalse($elements['upi']['#disabled']);
    $this->submit($user, ['upi' => '50607080', 'yse_userdata_title' => 'King']);
    $this->assertSame('Dean 1', $data->get('yse_userdata', $user->id(), 'title'));
    $this->assertSame('50607080', $data->get('yse_userdata', $user->id(), 'upi'));
    // Users without a CAS account are not updated.
    $this->assertFalse($this->build($admin)['title']['#disabled']);

    $this->config('yse_userdata.settings')->set('enable_directory_lookups', FALSE)->save();
    $this->assertNull($this->build($user));
  }

  /**
   * Tests the setting on the account settings page.
   */
  public function testSettings(): void {
    $this->config('system.site')->set('mail', 'site@example.com')->save();
    $form_state = (new FormState())->setValues([
      'enable_directory_lookups' => NULL,
      'anonymous' => 'Guest',
      'mail_notification_address' => '',
    ]);
    $this->container->get('form_builder')->submitForm(AccountSettingsForm::class, $form_state);
    $this->assertSame([], $form_state->getErrors());
    $this->assertFalse($this->config('yse_userdata.settings')->get('enable_directory_lookups'));
  }

  /**
   * Tests moving the titles that were entered on the form.
   */
  public function testMergeTitles(): void {
    require_once __DIR__ . '/../../../yse_userdata.post_update.php';
    $data = $this->container->get('user.data');
    $titles = [];
    foreach (['Entered', 'Both', 'Empty', 'Synced', 'Synced without title'] as $case) {
      $user = $this->createUser();
      $data->set('yse_userdata', $user->id(), 'utitle', $case === 'Empty' ? '' : 'By hand');
      if ($case !== 'Entered' && $case !== 'Synced without title') {
        $data->set('yse_userdata', $user->id(), 'title', 'Directory');
      }
      if (str_starts_with($case, 'Synced')) {
        $this->container->get('externalauth.authmap')->save($user, 'cas', 'netid' . $user->id());
      }
      $titles[$case] = $user->id();
    }
    $this->setSync(2);
    yse_userdata_post_update_merge_titles();
    $result = array_map(function ($uid) use ($data): array {
      $stored = $data->get('yse_userdata', $uid);
      ksort($stored);
      return $stored;
    }, $titles);
    $this->assertSame([
      'Entered' => ['title' => 'By hand'],
      'Both' => ['title' => 'By hand'],
      'Empty' => ['title' => 'Directory'],
      // This one would be replaced at the next login. Keep both.
      'Synced' => ['title' => 'Directory', 'utitle' => 'By hand'],
      'Synced without title' => ['title' => 'By hand'],
    ], $result);
  }

}
