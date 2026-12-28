<?php

declare(strict_types=1);

namespace Drupal\yse_cas_extras\Service;

use Drupal\cas\CasPropertyBag;
use Drupal\yse_userdata\YseUserdataManagerInterface;

/**
 * Gets directory data to add to the attributes from CAS.
 */
class CasBaggagehandler {

  public function __construct(
    protected YseUserdataManagerInterface $userdataManager,
  ) {}

  /**
   * Create new CasPropertyBag with CAS netid, and attributes if given.
   *
   * @param string $casusr
   *   Netid.
   * @param array|null $attributes
   *   Ex:  ['roles' => $roles, 'mail' => $cas_init_address ].
   *
   * @return \Drupal\cas\CasPropertyBag
   *   Returning a bag with cas handle and optional attributes.
   */
  public function openNewCasPropertyBag($casusr, $attributes = NULL) {
    $casbag = new CasPropertyBag($casusr);
    $casbag->setAttributes($attributes ?? []);
    return $casbag;
  }

  /**
   * Looks a user up in the directory.
   *
   * @param string $casusr
   *   Netid.
   *
   * @return array
   *   The attributes, or an empty array if the lookup failed.
   */
  public function pickAndPack($casusr) {
    return $this->userdataManager->lookupkey($casusr)?->fetchUserdata('yalesites_dirproxy') ?? [];
  }

}
