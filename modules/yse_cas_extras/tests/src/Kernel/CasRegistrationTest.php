<?php

declare(strict_types=1);

namespace Drupal\Tests\yse_cas_extras\Kernel;

use Drupal\cas\Exception\CasLoginException;
use Drupal\Core\Form\FormState;
use Drupal\yse_cas_extras\Form\BulkCasAddUsers;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests special cases of the registration, and adding users in bulk.
 */
#[Group('yse_accountmanager')]
#[RunTestsInSeparateProcesses]
class CasRegistrationTest extends CasUserTestBase {

  /**
   * Tests registrations without a record in the directory.
   */
  public function testRegistrationWithoutRecord(): void {
    $this->setSync(1);
    $this->directory->append(new Response(500, ['Content-Type' => 'text/xml']));
    $user = $this->logIn('as123');
    $this->assertSame('as123', $user->getAccountName());
    $this->assertSame([], $this->profiles());

    // The profile can use data from a migration.
    $this->container->get('cache.default')->set('hash:yse_accountmgr_migrateusers:bj45', [
      'name' => 'Bob Jones',
      'netid' => 'bj45',
      'primary_affiliation' => 'STUDENT',
      'degree' => 'MEM5',
      'joint' => 'Y',
      'jointdegree' => 'MBA',
      'expgraddate' => '2028-05-20',
    ]);
    $this->directory->append(new Response(200, [], '{"ServiceResponse":{}}'));
    $user = $this->logIn('bj45');
    $this->assertSame([
      [
        'title' => 'Bob Jones',
        'uid' => (int) $user->id(),
        'published' => TRUE,
        'type' => 'Student',
        'degree' => 'MEM',
        'extra' => 'Joint: MBA',
        'yse_netid' => 'bj45',
        'yse_alias_shortcut' => 'bob-jones',
        'student_year_integer' => '2028',
      ],
    ], $this->profiles());
  }

  /**
   * Tests two people with the same name.
   */
  public function testSameName(): void {
    $this->setSync(1);
    $this->addRecord();
    $this->logIn('as123');
    $this->addRecord(['NetId' => 'as456']);
    $this->expectException(CasLoginException::class);
    $this->expectExceptionMessage('There is already an account with username "Ann Smith"');
    $this->logIn('as456');
  }

  /**
   * Tests adding users in bulk.
   */
  public function testBulk(): void {
    $this->setSync(1);
    $form = $this->container->get('form_builder')->getForm('Drupal\cas\Form\BulkAddCasUsers');
    $this->assertSame([[BulkCasAddUsers::class, 'parseLines']], $form['actions']['submit']['#submit']);
    $form_state = (new FormState())->setValues([
      'roles' => ['authenticated' => 'authenticated', 'professor' => 0],
      'cas_usernames' => "as123\r\n  \r\n bj45 \r\nas123",
      'email_hostname' => 'example.com ',
    ]);
    BulkCasAddUsers::parseLines($form, $form_state);
    $batch = &batch_get();
    $operations = $batch['sets'][0]['operations'];
    $this->assertSame(['as123', 'bj45', 'as123'], array_map(fn (array $operation): string => $operation[1][0], $operations));
    $this->assertIsCallable($batch['sets'][0]['finished']);
    $batch = [];

    $this->addRecord();
    $this->directory->append(new Response(200, [], '{"ServiceResponse":{}}'));
    $context = [];
    foreach ($operations as [$callback, $arguments]) {
      $callback(...[...$arguments, &$context]);
    }
    $user = $this->loadUser('as123');
    $messages = $context['results']['messages'];
    $this->assertSame(['created', 'errors', 'already_exists'], array_keys($messages));
    $this->assertStringContainsString('>Ann Smith</a>', (string) $messages['created'][0]);
    $this->assertSame(['bj45'], $messages['errors']);
    $this->assertStringContainsString('/user/' . $user->id() . '/edit', (string) $messages['already_exists'][0]);
    // CAS Attributes maps the fields and roles.
    $this->assertSame('ann.smith@example.com', $user->getEmail());
    $this->assertTrue($user->hasRole('professor'));
    $this->assertCount(1, $this->profiles());
  }

}
