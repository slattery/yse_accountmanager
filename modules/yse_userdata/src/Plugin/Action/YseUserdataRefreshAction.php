<?php

declare(strict_types=1);

namespace Drupal\yse_userdata\Plugin\Action;

use Drupal\Core\Action\Attribute\Action;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\externalauth\AuthmapInterface;
use Drupal\user\UserDataInterface;
use Drupal\views_bulk_operations\Action\ViewsBulkOperationsActionBase;

/**
 * Copies the NetID and UPI from the profile of a user to the userdata store.
 */
#[Action(
  id: 'yse_userdata_refresh_action',
  label: new TranslatableMarkup('Populates fields in userdata store'),
  type: 'user',
)]
final class YseUserdataRefreshAction extends ViewsBulkOperationsActionBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected AuthmapInterface $authmap,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected UserDataInterface $userData,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public function execute($account = NULL) {
    // Without a CAS account there is limited utility.
    $netid = $account ? $this->authmap->get((int) $account->id(), 'cas') : NULL;
    if (!$account || empty($netid)) {
      $this->messenger()->addWarning($this->t('Cannot find authmap entry for @name. Skipping.', ['@name' => $account?->getDisplayName() ?? '']));
      return NULL;
    }
    $context = ['@name' => $account->getDisplayName(), '@netid' => $netid];

    // There should only be one matching profile.
    $storage = $this->entityTypeManager->getStorage('node');
    $nids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'yse_detail_profile')
      ->condition('field_yse_netid', $netid)
      ->exists('field_yse_upi')
      ->execute();

    if (!$nids) {
      $this->messenger()->addWarning($this->t('Cannot find profile for @name. Skipping.', $context));
      return NULL;
    }
    if (count($nids) > 1) {
      $this->messenger()->addWarning($this->t('Found multiple profiles with netid @netid for @name. Skipping.', $context));
      return NULL;
    }

    /** @var \Drupal\node\NodeInterface $profile */
    $profile = $storage->load(reset($nids));
    if (!$profile->isPublished()) {
      $this->messenger()->addWarning($this->t('Found unpublished profile for @name. Skipping.', $context));
      return NULL;
    }

    $upi = $profile->get('field_yse_upi')->getString();
    $this->userData->set('yse_userdata', $account->id(), 'upi', $upi);
    $this->userData->set('yse_userdata', $account->id(), 'netid', $profile->get('field_yse_netid')->getString());
    $this->messenger()->addMessage($this->t('Userdata store populated for @name @upi. Success.', $context + ['@upi' => $upi]));
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function access($object, ?AccountInterface $account = NULL, $return_as_object = FALSE) {
    /** @var \Drupal\user\UserInterface $object */
    return $object->access('edit', $account, $return_as_object);
  }

}
