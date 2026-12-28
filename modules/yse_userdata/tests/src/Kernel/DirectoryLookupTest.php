<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_userdata\Kernel;

use Drupal\Core\Logger\RfcLoggerTrait;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\Tests\yse_userdata\Traits\DirectoryTestTrait;
use Drupal\yse_userdata\Plugin\YseUserdata\YalesitesDirectoryProxy;
use Drupal\yse_userdata\YseUserdataInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LoggerInterface;

/**
 * Tests looking users up in the directory.
 */
#[Group('yse_accountmanager')]
#[RunTestsInSeparateProcesses]
class DirectoryLookupTest extends KernelTestBase implements LoggerInterface {

  use DirectoryTestTrait;
  use RfcLoggerTrait;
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
   * The messages in the log.
   */
  protected array $log = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig('yse_userdata');
    $this->setUpDirectory();
    $this->container->get('logger.factory')->addLogger($this);
  }

  /**
   * {@inheritdoc}
   */
  public function log($level, string|\Stringable $message, array $context = []): void {
    if ($context['channel'] === 'yse_userdata') {
      $this->log[] = strtr((string) $message, array_filter($context, 'is_string'));
    }
  }

  /**
   * Looks up a user in the directory.
   */
  protected function fetch(string $key, ?string $attribute = NULL): mixed {
    return $this->container->get('yse_userdata.manager')->lookupkey($key)->fetchUserdata('yalesites_dirproxy', $attribute);
  }

  /**
   * Tests a lookup by NetID and by UPI, and the cache.
   */
  public function testLookup(): void {
    $expected = [
      'firstname' => 'Ann',
      'lastname' => 'Smith',
      'email' => 'ann.smith@example.com',
      'title' => 'Professor',
      'department' => 'Forestry',
      'primary_affiliation' => 'FACULTY',
      'netid' => 'as123',
      'upi' => '10203040',
      'name' => 'Ann Smith',
      'hasFacultyRole' => 'Y',
    ];
    $manager = $this->container->get('yse_userdata.manager');
    $this->assertFalse($manager->has('AS123'));

    $this->addRecord();
    $this->assertSame($expected, $this->fetch('AS123'));
    $request = $this->requests[0]['request'];
    $this->assertSame('https://directory.example.com/lookup?outputformat=json&netid=as123', (string) $request->getUri());
    $this->assertSame('Basic ' . base64_encode('user:secret'), $request->getHeaderLine('Authorization'));
    $this->assertSame('Professor', $this->fetch('AS123', 'title'));
    $this->assertTrue($manager->has('AS123'));
    $this->assertSame(1, $manager->count());

    // A new object reads the cache.
    $this->assertTrue($manager->release('AS123'));
    $this->assertFalse($manager->release('AS123'));
    $this->assertSame($expected, $this->fetch('AS123'));
    $this->assertSame(YseUserdataInterface::LOADED_FROM_CACHE, $manager->lookupkey('AS123')->isUserdataLoaded('yalesites_dirproxy'));
    $this->assertCount(1, $this->requests);

    // Without the cache, there is a new request.
    $manager->deleteCachedUserdata('AS123');
    $manager->release('AS123');
    $this->addRecord(['DirectoryTitle' => 'Dean']);
    $this->assertSame('Dean', $this->fetch('AS123', 'title'));

    // The lookup by UPI is cached by NetID.
    $this->addRecord(['NetId' => 'bj45', 'Upi' => '50607080']);
    $this->assertSame('bj45', $this->fetch('50607080')['netid']);
    $this->assertStringEndsWith('&upi=50607080', (string) $this->requests[2]['request']->getUri());
    $this->assertSame('50607080', $this->fetch('bj45', 'upi'));
    $this->assertCount(3, $this->requests);

    $this->assertNull($manager->lookupkey(''));
    $this->assertSame([], $this->log);
    // Only some attributes can be fetched by name.
    $this->assertNull($this->fetch('as123', 'email'));
    $this->assertStringContainsString("Invalid Userdata key 'email' specified", $this->log[0]);
    $this->assertNull($manager->lookupkey('as123')->fetchUserdata('missing'));
  }

  /**
   * Tests that errors are logged, and don't stop a login.
   */
  public function testErrors(): void {
    foreach (self::errors() as $case => $arguments) {
      [$response, $message] = $arguments;
      $key = $arguments[2] ?? 'as123';
      $this->reset($key);
      $this->directory->append($response ? new Response(...$response) : new ConnectException('Down', new Request('GET', '/')));
      $this->assertSame([], $this->fetch($key), $case);
      $this->assertSame($message, $this->log[0], $case);
      $this->assertSame(0, $this->directory->count(), $case);
    }
  }

  /**
   * Forgets the previous lookup and its messages.
   */
  protected function reset(string $key): void {
    $manager = $this->container->get('yse_userdata.manager');
    $manager->release($key);
    $manager->deleteCachedUserdata($key);
    $this->log = [];
  }

  /**
   * Returns responses without a record. NULL is a failed connection.
   */
  protected static function errors(): array {
    $xml = '<s:Envelope xmlns:s="http://s"><l7:policyResult status="Assertion Falsified" xmlns:l7="http://l7"/></s:Envelope>';
    return [
      'no record' => [[200, [], '{"ServiceResponse":{}}'], 'Server did not contain a record for as123'],
      'empty record' => [
        [200, [], '{"ServiceResponse":{"Record":""}}'],
        'ServiceResponse did not return a record for as123',
      ],
      'error' => [
        [200, [], '{"root":{"message":"Not found"}}'],
        'Lookup did not return a record for as123: Not found',
      ],
      'not json' => [[200, [], '<html>'], 'json_decode failed with data of type NULL for user as123'],
      'client error' => [[403], 'A network error occurred.'],
      'connection' => [NULL, 'An error occurred.'],
      'server xml' => [[500, ['Content-Type' => 'text/xml; charset=utf-8'], $xml], 'Error: Assertion Falsified'],
      'server bad xml' => [
        [500, ['Content-Type' => 'text/xml'], '<a'],
        'Error: Gateway did not like this request.',
      ],
      'server json' => [
        [500, ['Content-Type' => 'application/json'], '{"Error":{"Message":"Broken"}}'],
        'Error: Broken',
      ],
      'server html' => [
        [502, ['Content-Type' => 'text/html'], 'Bad gateway'],
        'Error: Gateway did not like this request.',
      ],
      'upi' => [[200, [], '{"ServiceResponse":{}}'], 'Server did not contain a record for 10203040', '10203040'],
    ];
  }

  /**
   * Tests a site without a secrets file.
   */
  public function testNoSecrets(): void {
    unlink($this->privatePath . '/secrets.json');
    $this->assertSame([], $this->fetch('as123'));
    $this->assertSame('The credentials of the directory service are missing in private://secrets.json.', $this->log[0]);
    $this->assertSame([], $this->requests);
  }

  /**
   * Tests the attributes for the role mapping of CAS Attributes.
   */
  public function testRoles(): void {
    foreach (self::roles() as $case => [$record, $expected]) {
      $this->reset('as123');
      $this->addRecord($record + ['hasFacultyRole' => 'N']);
      $roles = array_filter($this->fetch('as123'), fn (string $key): bool => str_starts_with($key, 'has'), ARRAY_FILTER_USE_KEY);
      $this->assertEquals($expected, $roles, $case);
    }
  }

  /**
   * Returns directory records and the resulting roles.
   */
  protected static function roles(): array {
    return [
      'none' => [[], []],
      'faculty' => [['hasFacultyRole' => 'Y'], ['hasFacultyRole' => 'Y']],
      'faculty postdoc' => [
        ['hasFacultyRole' => 'Y', 'DirectoryTitle' => 'Post-Doc Associate'],
        ['hasFacultyRole' => 'N', 'hasStaffRole' => 'Y'],
      ],
      'postgrad' => [['DirectoryTitle' => 'Postgraduate'], []],
      'employee' => [['hasEmployeeRole' => 'Y'], ['hasEmployeeRole' => 'Y', 'hasStaffRole' => 'Y']],
      'faculty employee' => [
        ['hasFacultyRole' => 'Y', 'hasEmployeeRole' => 'Y'],
        ['hasFacultyRole' => 'N', 'hasEmployeeRole' => 'Y', 'hasStaffRole' => 'Y'],
      ],
      'affiliate' => [['hasAffiliateRole' => 'Y'], ['hasAffiliateRole' => 'Y', 'hasStaffRole' => 'Y']],
      'staff' => [['hasStaffRole' => 'Y'], ['hasStaffRole' => 'Y']],
      'student' => [
        ['hasStudentRole' => 'Y', 'hasMemberRole' => 'Y'],
        ['hasStudentRole' => 'Y', 'hasMemberRole' => 'Y'],
      ],
      'alumnus' => [['hasAlumnusRole' => 'Y'], ['hasAlumnusRole' => 'Y']],
    ];
  }

  /**
   * Tests storing data for a user.
   */
  public function testStoredData(): void {
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $user = $this->createUser();
    $userdata = $this->container->get('yse_userdata.manager')->lookupkey('as123');
    $this->assertNull($userdata->getUserdata($user, 'title'));
    $this->assertSame('Dean', $userdata->setUserdata($user->id(), 'title', 'Dean'));
    $this->assertSame('Dean', $userdata->getUserdata($user, 'title'));
    $this->assertSame(['title' => 'Dean'], $userdata->getUserdata($user));
    // A UPI is not a user ID, and NetIDs need CAS.
    $this->assertNull($userdata->setUserdata('10203040', 'title', 'Dean'));
    $this->assertStringContainsString('UPI submitted', $this->log[0]);
    $this->assertNull($userdata->setUserdata('as123', 'title', 'Dean'));
  }

  /**
   * Tests the plugin and its settings.
   */
  public function testPlugin(): void {
    $definition = $this->container->get('plugin.manager.yse_userdata')->getDefinition('yalesites_dirproxy');
    $this->assertSame(YalesitesDirectoryProxy::class, $definition['class']);
    $this->assertSame('Yalesites Directory Proxy Lookup', (string) $definition['title']);

    // The cache can be disabled for the plugin.
    $cache = [
      'override' => TRUE,
      'settings' => ['enabled' => FALSE, 'expiration' => 900, 'disallowed_paths' => []],
    ];
    $this->config('yse_userdata.yse_userdata_plugin.yalesites_dirproxy')->set('configuration', ['cache' => $cache])->save();
    $manager = $this->container->get('yse_userdata.manager');
    foreach ([1, 2] as $count) {
      $this->addRecord();
      $this->fetch('as123');
      $manager->release('as123');
      $this->assertCount($count, $this->requests);
    }
  }

}
