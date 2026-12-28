<?php

declare(strict_types=1);

namespace Drupal\yse_cas_extras\Subscriber;

use Drupal\cas\Event\CasPostLoginEvent;
use Drupal\cas\Service\CasUserManager;
use Drupal\cas_attributes\Model\SyncFrequency;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\yse_userdata\YseUserdataManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Updates the stored directory data of a user after a login.
 */
class CasPostLoginEventSubscriber implements EventSubscriberInterface {

  public function __construct(
    protected YseUserdataManagerInterface $userdataManager,
    protected CasUserManager $casUserManager,
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [CasPostLoginEvent::class => [['onPostLogin', 21]]];
  }

  /**
   * Stores the title and UPI, if CAS Attributes maps fields on every login.
   */
  public function onPostLogin(CasPostLoginEvent $event): void {
    if ($this->configFactory->get('cas_attributes.settings')->get('field.sync_frequency') !== SyncFrequency::EveryLogin->value) {
      return;
    }
    $uid = $event->getAccount()->id();
    $netid = $this->casUserManager->getCasUsernameForAccount((int) $uid);
    if (!$netid) {
      return;
    }
    $lookup = $this->userdataManager->lookupkey($netid);
    // This is cached, unless the lookup before the login failed.
    $data = $lookup->fetchUserdata('yalesites_dirproxy') ?? [];
    foreach (['title', 'upi'] as $key) {
      if (!empty($data[$key])) {
        $lookup->setUserdata($uid, $key, $data[$key]);
      }
    }
  }

}
