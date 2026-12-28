<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_userdata\Traits;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

/**
 * Provides a directory service, a secrets file and the profile content type.
 */
trait DirectoryTestTrait {

  /**
   * The responses of the directory.
   */
  protected MockHandler $directory;

  /**
   * The requests to the directory.
   */
  protected array $requests = [];

  /**
   * The directory of the private files. It has to be on a real file system.
   */
  protected string $privatePath;

  /**
   * {@inheritdoc}
   */
  protected function setUpFilesystem(): void {
    parent::setUpFilesystem();
    $this->privatePath = sys_get_temp_dir() . '/yse_private_' . bin2hex(random_bytes(8));
    mkdir($this->privatePath);
    $this->setSetting('file_private_path', $this->privatePath);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if (is_file($this->privatePath . '/secrets.json')) {
      unlink($this->privatePath . '/secrets.json');
    }
    if (is_file($this->privatePath . '/.htaccess')) {
      unlink($this->privatePath . '/.htaccess');
    }
    rmdir($this->privatePath);
    parent::tearDown();
  }

  /**
   * Replaces the HTTP client and writes the secrets file.
   */
  protected function setUpDirectory(): void {
    $this->directory = new MockHandler();
    $stack = HandlerStack::create($this->directory);
    $stack->push(Middleware::history($this->requests));
    $this->container->set('http_client', new Client(['handler' => $stack]));
    file_put_contents($this->privatePath . '/secrets.json', json_encode([
      'ys_directory_service_host' => 'directory.example.com',
      'ys_directory_service_path' => 'lookup',
      'ys_directory_service_name' => 'user',
      'ys_directory_service_pass' => 'secret',
    ]));
  }

  /**
   * Adds a directory record to the responses.
   */
  protected function addRecord(array $record = []): void {
    $this->directory->append(new Response(200, [], json_encode(['ServiceResponse' => ['Record' => $record + self::record()]])));
  }

  /**
   * Returns the directory record of Ann.
   */
  protected static function record(): array {
    return [
      'FirstName' => 'Ann',
      'LastName' => 'Smith',
      'EmailAddress' => 'ann.smith@example.com',
      'DirectoryTitle' => 'Professor',
      'DepartmentName' => 'Forestry',
      'PrimaryAffiliation' => 'FACULTY',
      'NetId' => 'as123',
      'Upi' => '10203040',
      'hasFacultyRole' => 'Y',
    ];
  }

  /**
   * Creates the content type and vocabularies of the YSE site.
   */
  protected function setUpProfiles(): void {
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installSchema('node', ['node_access']);
    NodeType::create(['type' => 'yse_detail_profile', 'name' => 'Profile'])->save();
    $fields = [
      'field_profile_name_surnames' => 'string',
      'field_profile_name_given' => 'string',
      'field_contact_email' => 'email',
      'field_yse_netid' => 'string',
      'field_yse_upi' => 'string',
      'field_student_year_integer' => 'integer',
      'field_yse_alias_shortcut' => 'string',
      'field_profile_position' => 'string',
      'field_student_degree_type_taxref' => 'entity_reference',
      'field_student_degree_xtra_taxref' => 'entity_reference',
      'field_primary_restype_taxref' => 'entity_reference',
    ];
    foreach ($fields as $name => $type) {
      FieldStorageConfig::create([
        'field_name' => $name,
        'entity_type' => 'node',
        'type' => $type,
        'settings' => $type === 'entity_reference' ? ['target_type' => 'taxonomy_term'] : [],
      ])->save();
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'node', 'bundle' => 'yse_detail_profile'])->save();
    }
    $terms = [
      'admin_primary_resource_types' => ['Faculty', 'Staff', 'Student', 'Postdoc'],
      'student_degree_types' => ['MEM', 'PhD'],
      'student_degrees_extra' => ['Joint: MBA'],
    ];
    foreach ($terms as $vocabulary => $names) {
      Vocabulary::create(['vid' => $vocabulary, 'name' => $vocabulary])->save();
      foreach ($names as $name) {
        Term::create(['vid' => $vocabulary, 'name' => $name])->save();
      }
    }
  }

  /**
   * Returns the values of all profiles.
   */
  protected function profiles(): array {
    $profiles = [];
    foreach (Node::loadMultiple() as $node) {
      $values = [
        'title' => $node->label(),
        'uid' => (int) $node->getOwnerId(),
        'published' => $node->isPublished(),
        'type' => $node->get('field_primary_restype_taxref')->entity?->label(),
        'degree' => $node->get('field_student_degree_type_taxref')->entity?->label(),
        'extra' => $node->get('field_student_degree_xtra_taxref')->entity?->label(),
      ];
      foreach (['yse_netid', 'yse_upi', 'yse_alias_shortcut', 'profile_position', 'student_year_integer'] as $field) {
        $values[$field] = $node->get("field_$field")->value;
      }
      $profiles[] = array_filter($values, fn ($value): bool => $value !== NULL);
    }
    return $profiles;
  }

}
