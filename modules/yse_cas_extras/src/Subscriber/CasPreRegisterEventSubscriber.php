<?php

declare(strict_types=1);

namespace Drupal\yse_cas_extras\Subscriber;

use Drupal\cas\Event\CasPreRegisterEvent;
use Drupal\cas_attributes\Model\SyncFrequency;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\yse_cas_extras\Service\CasBaggagehandler;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Adds directory data to the CAS attributes when a user is registered.
 */
class CasPreRegisterEventSubscriber implements EventSubscriberInterface {

  public function __construct(
    protected CasBaggagehandler $baggageHandler,
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Fill the bag before CAS Attributes maps it to fields and roles, with the
    // priority -1. A higher number runs first.
    return [CasPreRegisterEvent::class => [['onPreRegister', 10]]];
  }

  /**
   * Adds directory data, unless CAS Attributes never maps fields.
   */
  public function onPreRegister(CasPreRegisterEvent $event): void {
    if ($this->configFactory->get('cas_attributes.settings')->get('field.sync_frequency') === SyncFrequency::Never->value) {
      return;
    }
    $bag = $event->getCasPropertyBag();
    $netid = $bag->getOriginalUsername();
    // This is the NetID, not the ID of the Drupal user.
    $bag->setAttributes(array_merge($bag->getAttributes(), ['uid' => $netid], $this->baggageHandler->pickAndPack($netid)));

    // Use the first and last name as the Drupal username. Otherwise, CAS would
    // use the NetID. The authmap table of External Authentication connects the
    // NetID to the account.
    $name = $bag->getAttribute('name');
    if (is_string($name) && $name !== '') {
      $event->setDrupalUsername($name);
    }
  }

}
