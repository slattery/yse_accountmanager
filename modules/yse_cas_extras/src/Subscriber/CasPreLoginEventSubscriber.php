<?php

declare(strict_types=1);

namespace Drupal\yse_cas_extras\Subscriber;

use Drupal\cas\Event\CasPreLoginEvent;
use Drupal\cas\Service\CasUserManager;
use Drupal\cas_attributes\Model\SyncFrequency;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\yse_cas_extras\Service\CasBaggagehandler;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds directory data to the CAS attributes when a user logs in.
 */
class CasPreLoginEventSubscriber implements EventSubscriberInterface {

  public function __construct(
    protected CasBaggagehandler $baggageHandler,
    protected CasUserManager $casUserManager,
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Fill the bag before CAS Attributes maps it to fields and roles, with the
    // priority 20. A higher number runs first.
    return [CasPreLoginEvent::class => [['onPreLogin', 21]]];
  }

  /**
   * Adds directory data, if CAS Attributes maps fields on every login.
   *
   * The Drupal username is not changed: it is set at registration. CAS finds
   * the account by its NetID in the authmap table of External Authentication.
   */
  public function onPreLogin(CasPreLoginEvent $event): void {
    if ($this->configFactory->get('cas_attributes.settings')->get('field.sync_frequency') !== SyncFrequency::EveryLogin->value) {
      return;
    }
    $netid = $this->casUserManager->getCasUsernameForAccount((int) $event->getAccount()->id());
    if (!$netid) {
      return;
    }
    $bag = $event->getCasPropertyBag();
    // This is the NetID, not the ID of the Drupal user.
    $bag->setAttributes(array_merge($bag->getAttributes(), ['uid' => $netid], $this->baggageHandler->pickAndPack($netid)));
  }

}
