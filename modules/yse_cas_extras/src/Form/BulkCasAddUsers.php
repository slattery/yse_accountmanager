<?php

declare(strict_types=1);

namespace Drupal\yse_cas_extras\Form;

use Drupal\cas\CasPropertyBag;
use Drupal\cas\Event\CasPreRegisterEvent;
use Drupal\cas\Exception\CasLoginException;
use Drupal\cas\Form\BulkAddCasUsers;
use Drupal\cas\Model\CasLoginExceptionType;
use Drupal\Component\Utility\Html;
use Drupal\Core\Form\FormStateInterface;
use Drupal\user\Entity\User;
use Drupal\user\RoleInterface;

/**
 * Callbacks for the form of CAS that adds users in bulk.
 *
 * They replace those of CAS, to add data from the directory.
 *
 * @see yse_cas_extras_form_bulk_add_cas_users_alter()
 */
class BulkCasAddUsers {

  /**
   * Submit callback that starts a batch to create the users.
   */
  public static function parseLines(array &$form, FormStateInterface $form_state): void {
    $roles = array_filter($form_state->getValue('roles'));
    unset($roles[RoleInterface::AUTHENTICATED_ID]);
    $roles = array_keys($roles);

    $cas_usernames = preg_split('/[\n\r]+/', trim($form_state->getValue('cas_usernames'), " \n\r\t\v\0"));
    $email_hostname = trim($form_state->getValue('email_hostname'), " \n\r\t\v\0");

    $operations = [];
    // The CAS usernames are netids.
    foreach ($cas_usernames as $cas_username) {
      $cas_username = trim($cas_username, " \n\r\t\v\0");
      if (!empty($cas_username)) {
        $operations[] = [
          [static::class, 'userAdd'],
          [$cas_username, $roles, $email_hostname],
        ];
      }
    }

    batch_set([
      'title' => t('Creating YSE CAS users...'),
      'operations' => $operations,
      'finished' => [BulkAddCasUsers::class, 'userAddFinished'],
      'progress_message' => t('Processed @current out of @total.'),
    ]);
  }

  /**
   * Perform a single CAS user creation batch operation.
   *
   * Callback for batch_set().
   *
   * @param string $cas_username
   *   The CAS username. The Drupal username will be the name from the
   *   directory.
   * @param array $roles
   *   An array of roles to assign to the user.
   * @param string $email_hostname
   *   The hostname to combine with the username to create the email address.
   * @param array $context
   *   The batch context array, passed by reference.
   */
  public static function userAdd(string $cas_username, array $roles, string $email_hostname, array &$context): void {
    $cas_user_manager = \Drupal::service('cas.user_manager');

    // Skip a line if a Drupal user is found.
    $existing_uid = $cas_user_manager->getUidForCasUsername($cas_username);
    if ($existing_uid) {
      $context['results']['messages']['already_exists'][] = User::load($existing_uid)?->toLink(NULL, 'edit-form')->toString() ?? Html::escape($cas_username);
      return;
    }

    // Do the same as CAS at an automatic registration. There is no ticket to
    // parse, so preserve the manual role choices and have a fallback email.
    $properties = ['roles' => $roles, 'mail' => $cas_username . '@' . $email_hostname];
    $bag = new CasPropertyBag($cas_username);
    $bag->setAttributes($properties);
    $event = new CasPreRegisterEvent($bag);
    $event->setPropertyValues($properties);

    // The subscriber of this module adds the attributes from the directory,
    // then CAS Attributes maps them to fields and roles.
    \Drupal::service('event_dispatcher')->dispatch($event);

    try {
      if (empty($bag->getAttribute('email'))) {
        throw new CasLoginException('Cannot register, CAS user not found.', CasLoginExceptionType::SubscriberDeniedRegistration);
      }
      // After this, ExternalAuthRegisterEventSubscriber stores the data and
      // creates a profile.
      $user = $cas_user_manager->register($cas_username, $event->getDrupalUsername(), $event->getPropertyValues());
      $context['results']['messages']['created'][] = $user->toLink()->toString();
    }
    catch (CasLoginException $e) {
      \Drupal::logger('cas')->error('CasLoginException when registering user with name %name: %e', [
        '%name' => $cas_username,
        '%e' => $e->getMessage(),
      ]);
      $context['results']['messages']['errors'][] = $cas_username;
    }
  }

}
