<?php

declare(strict_types=1);

namespace Drupal\yse_cas_extras\Subscriber;

use Drupal\cas_attributes\Model\SyncFrequency;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\externalauth\Event\ExternalAuthEvents;
use Drupal\externalauth\Event\ExternalAuthRegisterEvent;
use Drupal\yse_userdata\Traits\YseProfileRepackagingTrait;
use Drupal\yse_userdata\YseUserdataManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Stores directory data and creates a profile after a user is registered.
 */
class ExternalAuthRegisterEventSubscriber implements EventSubscriberInterface {

  use YseProfileRepackagingTrait;

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected LoggerInterface $logger,
    protected YseUserdataManagerInterface $userdataManager,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected CacheBackendInterface $cache,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [ExternalAuthEvents::REGISTER => [['onRegister', 1]]];
  }

  /**
   * Stores directory data and creates a profile for users from CAS.
   *
   * Nothing is done if CAS Attributes never maps fields.
   */
  public function onRegister(ExternalAuthRegisterEvent $event): void {
    if ($event->getProvider() !== 'cas'
      || $this->configFactory->get('cas_attributes.settings')->get('field.sync_frequency') === SyncFrequency::Never->value) {
      return;
    }
    $netid = $event->getAuthname();
    $uid = $event->getAccount()->id();

    $lookup = $this->userdataManager->lookupkey($netid);
    $data = $lookup?->fetchUserdata('yalesites_dirproxy') ?? [];
    foreach (['title', 'upi', 'netid'] as $key) {
      if (!empty($data[$key])) {
        $lookup->setUserdata($uid, $key, $data[$key]);
      }
    }

    // Create a profile stub, unless there is a profile already.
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

    // Might change to tempstore over cache, more appropriate.
    $cache = $this->cache->get("hash:yse_accountmgr_migrateusers:{$netid}");
    $data = array_merge($cache && is_array($cache->data) ? $cache->data : [], $data);
    if (empty($data['name'])) {
      $this->logger->warning('No profile was created for %netid, because the directory lookup did not return a name.', ['%netid' => $netid]);
      return;
    }
    $storage->create([
      'type' => 'yse_detail_profile',
      'uid' => $uid,
    ] + $this->profileprep($data))->save();
  }

}
