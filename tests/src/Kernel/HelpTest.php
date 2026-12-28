<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_accountmanager\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests installing all modules, and their help.
 */
#[Group('yse_accountmanager')]
#[RunTestsInSeparateProcesses]
class HelpTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'help'];

  /**
   * Tests the help pages and topics.
   */
  public function testHelp(): void {
    $this->installEntitySchema('user');
    $this->installConfig(['system', 'user']);
    $this->installSchema('user', ['users_data']);
    $this->container->get('module_installer')->install(['yse_accountmanager', 'yse_cas_extras', 'ys_secrets']);
    $this->container = \Drupal::getContainer();
    $this->setUpCurrentUser([], ['access help pages', 'administer account settings', 'administer users']);

    $topics = [
      'yse_accountmanager' => ['yse_accountmanager.migration', 'add_profiles: true'],
      'yse_userdata' => ['yse_userdata.attributes', '<a href="/admin/config/people/accounts">'],
      'yse_cas_extras' => ['yse_cas_extras.accounts', '<a href="/admin/config/people/cas/attributes">'],
    ];
    foreach ($topics as $module => [$topic, $text]) {
      $this->assertStringContainsString('href="/admin/help/topic/' . $topic . '"', $this->getPage("/admin/help/$module"));
      $this->assertStringContainsString($text, $this->getPage("/admin/help/topic/$topic"));
    }
  }

  /**
   * Requests a page and returns its HTML.
   */
  protected function getPage(string $path): string {
    $response = $this->container->get('http_kernel')->handle(Request::create($path));
    $this->assertSame(200, $response->getStatusCode(), $path);
    return (string) $response->getContent();
  }

}
