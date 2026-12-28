<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cas_extras\Kernel;

use Drupal\yse_cas_extras\Form\BulkCasAddUsers;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests accounts that are registered and logged in with CAS.
 */
#[Group('yse_accountmanager')]
#[RunTestsInSeparateProcesses]
class CasUserTest extends CasUserTestBase {

  /**
   * Tests a registration, and a login with directory data on every login.
   */
  public function testEveryLogin(): void {
    $this->setSync(2);
    $this->addRecord();
    $user = $this->logIn('as123');
    $this->assertSame('Ann Smith', $user->getAccountName());
    $this->assertSame('ann.smith@example.com', $user->getEmail());
    $this->assertTrue($user->hasRole('professor'));
    $this->assertSame(['netid' => 'as123', 'title' => 'Professor', 'upi' => '10203040'], $this->stored($user));
    $profile = [
      'title' => 'Ann Smith',
      'uid' => (int) $user->id(),
      'published' => TRUE,
      'type' => 'Faculty',
      'yse_netid' => 'as123',
      'yse_upi' => '10203040',
      'yse_alias_shortcut' => 'ann-smith',
      'profile_position' => 'Professor',
    ];
    $this->assertSame([$profile], $this->profiles());

    // CAS finds the account by the NetID in the authmap table. The name of the
    // Drupal account stays, also if it changes in the directory.
    $this->addRecord([
      'LastName' => 'Jones',
      'EmailAddress' => 'ann.jones@example.com',
      'DirectoryTitle' => 'Dean',
      'hasFacultyRole' => 'N',
    ]);
    $again = $this->logIn('as123');
    $this->assertSame($user->id(), $again->id());
    $this->assertSame('Ann Smith', $again->getAccountName());
    $this->assertSame('ann.jones@example.com', $again->getEmail());
    // Roles are added, but not removed: the module only passes on roles with
    // the value Y, and CAS Attributes ignores missing attributes.
    $this->assertTrue($again->hasRole('professor'));
    $this->assertSame('Dean', $this->stored($again)['title']);
    $this->assertSame([$profile], $this->profiles());

    // Users can still log in if the directory is not available.
    $this->directory->append(new Response(503, ['Content-Type' => 'text/xml']));
    $again = $this->logIn('as123');
    $this->assertSame('ann.jones@example.com', $again->getEmail());
    $this->assertSame('Dean', $this->stored($again)['title']);
  }

  /**
   * Tests directory data at the registration only.
   */
  public function testInitialRegistration(): void {
    $this->setSync(1);
    $this->addRecord();
    $user = $this->logIn('as123');
    $this->assertSame('Ann Smith', $user->getAccountName());
    $this->assertSame('ann.smith@example.com', $user->getEmail());
    $this->assertCount(1, $this->profiles());
    $this->container->get('user.data')->set('yse_userdata', $user->id(), 'title', 'By hand');
    $this->logIn('as123');
    $this->assertSame('By hand', $this->stored($user)['title']);
    $this->assertCount(1, $this->requests);
  }

  /**
   * Tests a site that never looks users up in the directory.
   */
  public function testNever(): void {
    $this->setSync(0);
    $user = $this->logIn('as123');
    $this->assertSame('as123', $user->getAccountName());
    $this->assertSame('as123@example.com', $user->getEmail());
    $this->assertSame([], $this->stored($user));
    // Users can't be added in bulk, because this needs the directory.
    $context = [];
    BulkCasAddUsers::userAdd('bj45', [], 'example.com', $context);
    $this->assertSame(['errors' => ['bj45']], $context['results']['messages']);
    $this->assertSame([], $this->profiles());
    $this->assertSame([], $this->requests);
  }

}
