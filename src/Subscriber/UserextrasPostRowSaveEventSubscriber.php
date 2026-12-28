<?php

declare(strict_types=1);

namespace Drupal\yse_accountmanager\Subscriber;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\externalauth\AuthmapInterface;
use Drupal\migrate\Event\MigrateEvents;
use Drupal\migrate\Event\MigratePostRowSaveEvent;
use Drupal\user\UserDataInterface;
use Drupal\yse_userdata\Traits\YseProfileRepackagingTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds a CAS account and a profile to users that are created by a migration.
 *
 * Migrations select this with add_cas and add_profiles in their source.
 */
class UserextrasPostRowSaveEventSubscriber implements EventSubscriberInterface {

  use YseProfileRepackagingTrait;

  public function __construct(
    protected AuthmapInterface $authmap,
    protected UserDataInterface $userData,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [MigrateEvents::POST_ROW_SAVE => ['onPostRowSave']];
  }

  /**
   * Adds the CAS account and the profile of a migrated user.
   */
  public function onPostRowSave(MigratePostRowSaveEvent $event): void {
    $configuration = $event->getMigration()->getSourceConfiguration();
    $add_cas = !empty($configuration['add_cas']);
    $add_profiles = !empty($configuration['add_profiles']);
    if (!$add_cas && !$add_profiles) {
      return;
    }

    $source = $event->getRow()->getSource();
    $destination = $event->getRow()->getDestination();
    if (empty($source['email'])) {
      return;
    }
    /** @var \Drupal\user\UserInterface[] $accounts */
    $accounts = $this->entityTypeManager->getStorage('user')->loadByProperties(['mail' => $source['email']]);
    $account = reset($accounts);
    if (!$account) {
      return;
    }

    $uid = $account->id();
    $netid = (string) ($source['netid'] ?? '');
    $this->userData->set('yse_userdata', $uid, 'netid', $netid);
    $this->userData->set('yse_userdata', $uid, 'upi', $source['upi'] ?? NULL);

    if ($add_cas && $netid !== '') {
      $this->authmap->save($account, 'cas', $netid);
    }
    if ($add_profiles) {
      $this->addProfile((int) $uid, $netid, array_merge($source, $destination));
    }
  }

  /**
   * Creates a profile stub, unless there is a profile already.
   */
  protected function addProfile(int $uid, string $netid, array $data): void {
    $storage = $this->entityTypeManager->getStorage('node');
    $has_profile = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'yse_detail_profile')
      ->condition('field_yse_netid', $netid)
      ->range(0, 1)
      ->execute();
    if ($has_profile) {
      return;
    }

    if (empty($data['name'])) {
      $data['name'] = implode(' ', array_filter([$data['firstname'] ?? '', $data['lastname'] ?? '']));
    }
    $roles = (array) ($data['roles'] ?? []);
    $data['primary_affiliation'] = strtoupper((string) reset($roles));
    $storage->create([
      'type' => 'yse_detail_profile',
      'uid' => $uid,
    ] + $this->profileprep($data))->save();
  }

}
