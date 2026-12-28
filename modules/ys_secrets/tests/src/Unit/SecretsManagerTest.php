<?php

declare(strict_types=1);

namespace Drupal\Tests\ys_secrets\Unit;

use Drupal\Core\File\FileSystemInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\ys_secrets\SecretsManager;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests reading the secrets file.
 */
#[CoversClass(SecretsManager::class)]
#[Group('yse_accountmanager')]
class SecretsManagerTest extends UnitTestCase {

  /**
   * Creates the service.
   */
  protected function manager(string|false $path): SecretsManager {
    $file_system = $this->createStub(FileSystemInterface::class);
    $file_system->method('realpath')->willReturn($path);
    return new SecretsManager($file_system);
  }

  /**
   * Tests getting a secret.
   */
  public function testGet(): void {
    $root = vfsStream::setup('private', NULL, ['secrets.json' => '{"key":"value","number":5}', 'broken.json' => '{'])->url();
    $manager = $this->manager("$root/secrets.json");
    $this->assertSame('value', $manager->get('key'));
    $this->assertSame('5', $manager->get('number'));
    $this->assertSame('', $manager->get('missing'));
    $this->assertSame('', $this->manager("$root/broken.json")->get('key'));
    $this->assertSame('', $this->manager("$root/missing.json")->get('key'));
    // There is no private directory.
    $this->assertSame('', $this->manager(FALSE)->get('key'));
  }

  /**
   * Tests disabling a form element.
   */
  public function testDisableField(): void {
    $field = ['#type' => 'textfield'];
    $this->manager(FALSE)->disableField($field);
    $this->assertSame('disabled', $field['#attributes']['disabled']);
    $this->assertStringContainsString('secrets.json', $field['#description']);
  }

}
