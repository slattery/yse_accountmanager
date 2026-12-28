<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_userdata\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\yse_userdata\Traits\DirectoryTestTrait;
use Drupal\yse_userdata\Config\YalesitesDirectoryProxyConfigOverrides;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests replacing placeholders in configuration with secrets.
 */
#[Group('yse_accountmanager')]
#[RunTestsInSeparateProcesses]
class SecretsOverridesTest extends KernelTestBase {

  use DirectoryTestTrait;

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
   * Tests the overrides.
   */
  public function testOverrides(): void {
    $name = YalesitesDirectoryProxyConfigOverrides::CONFIG_PATH;
    $overrides = new YalesitesDirectoryProxyConfigOverrides();
    $this->config($name)->set('ys_directory_service_host', 'real.example.com')->set('ys_directory_service_path', 'HIDDEN')->save();
    // Without a secrets file, only real values are kept.
    $this->assertSame([
      'ys_directory_service_host' => 'real.example.com',
      'ys_directory_service_path' => NULL,
      'ys_directory_service_name' => NULL,
      'ys_directory_service_pass' => NULL,
    ], $overrides->loadOverrides([$name])[$name]);

    file_put_contents($this->privatePath . '/secrets.json', '{"ys_directory_service_path":"lookup","ys_directory_service_name":"user","l7_pass":"old"}');
    $this->assertSame([
      'ys_directory_service_host' => 'real.example.com',
      'ys_directory_service_path' => 'lookup',
      'ys_directory_service_name' => 'user',
      'ys_directory_service_pass' => 'old',
    ], $overrides->loadOverrides([$name])[$name]);
    $this->assertSame([], $overrides->loadOverrides(['system.site']));
  }

}
