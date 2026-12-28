<?php

declare(strict_types=1);

namespace Drupal\yse_userdata;

use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\user\Entity\User;
use Drupal\user\UserDataInterface;
use Drupal\user\UserInterface;
use Drupal\yse_userdata\Plugin\YseUserdataPluginManager;
use Psr\Log\LoggerInterface;

/**
 * A YSE userdata object.
 *
 * HUGE debt to https://git.drupalcode.org/project/file_mdm for its example of
 * a plugin structure.
 */
class YseUserdata implements YseUserdataInterface {

  /**
   * The YseUserdata plugin manager.
   *
   * @var \Drupal\yse_userdata\Plugin\YseUserdataPluginManager
   */
  protected $pluginManager;

  /**
   * The yse_userdata logger.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  /**
   * The lookup string, should represent the upi or netid of person.
   *
   * @var string
   */
  protected $lookupkey = '';

  /**
   * The netid of person.
   *
   * @var string
   */
  protected $netid = '';

  /**
   * The user data service.
   *
   * @var \Drupal\user\UserDataInterface
   */
  protected $userData;

  /**
   * The array of YseUserdata plugins.
   *
   * @var \Drupal\yse_userdata\Plugin\YseUserdataPluginInterface[]
   */
  protected $plugins = [];

  /**
   * Constructs a YseUserdata object.
   *
   * @param \Drupal\yse_userdata\Plugin\YseUserdataPluginManager $plugin_manager
   *   The file userdata plugin manager.
   * @param \Psr\Log\LoggerInterface $logger_interface
   *   The logger service.
   * @param string $lookup_key
   *   The netid or UPI used to find a record.
   * @param string|null $net_id
   *   The NetID of the record. Needed if we are accessing cache or user.data
   *   store. NULL if we look up a UPI.
   * @param \Drupal\user\UserDataInterface $user_data
   *   The user data service.
   */
  public function __construct(YseUserdataPluginManager $plugin_manager, LoggerInterface $logger_interface, $lookup_key, $net_id, UserDataInterface $user_data) {
    $this->pluginManager = $plugin_manager;
    $this->logger = $logger_interface;
    $this->lookupkey = $lookup_key;
    $this->netid = $net_id;
    $this->userData = $user_data;
  }

  /**
   * {@inheritdoc}
   */
  public function getLookupkey() {
    // If there is just a netid and nothing else, assume that is the lookupkey.
    return $this->lookupkey ?: $this->netid;
  }

  /**
   * {@inheritdoc}
   */
  public function getNetid() {
    return $this->netid;
  }

  /**
   * {@inheritdoc}
   */
  public function getYseUserdataPlugin($plugin_id) {
    if (!isset($this->plugins[$plugin_id])) {
      try {
        $plugin = $this->pluginManager->createInstance($plugin_id);
      }
      catch (PluginNotFoundException) {
        return NULL;
      }
      // The netid is not known yet if we look up a UPI.
      if ($this->netid) {
        $plugin->setNetid($this->netid);
      }
      $plugin->setLookupkey($this->lookupkey);
      $this->plugins[$plugin_id] = $plugin;
    }
    return $this->plugins[$plugin_id];
  }

  /**
   * {@inheritdoc}
   */
  public function getExpectedKeys($plugin_id, $options = NULL) {
    // Check to see if the keys we need to do the job are present.
    try {
      if ($plugin = $this->getYseUserdataPlugin($plugin_id)) {
        $keys = $plugin->getExpectedKeys($options);
      }
      else {
        $keys = NULL;
      }
    }
    catch (\Exception $e) {
      $this->logger->error('Error getting expected keys for @userdata userdata for @lookupkey. Message: @message', [
        '@userdata' => $plugin_id ?? '',
        '@lookupkey' => $this->lookupkey ?? '',
        '@message' => $e->getMessage() ?? '',
      ]);
      $keys = NULL;
    }
    return $keys;
  }

  /**
   * {@inheritdoc}
   */
  public function fetchUserdata($plugin_id, $key = NULL) {
    try {
      if ($plugin = $this->getYseUserdataPlugin($plugin_id)) {
        $userdata = $plugin->fetchUserdata($key);
      }
      else {
        $userdata = NULL;
      }
    }
    catch (\Exception $e) {
      $this->logger->error('Error getting @plugin_id@key userdata for @lookupkey. Message: @message', [
        '@plugin_id' => $plugin_id ?? '',
        '@key' => $key ? ' (' . var_export($key, TRUE) . ')' : '',
        '@lookupkey' => $this->lookupkey ?? '',
        '@message' => $e->getMessage() ?? '',
      ]);
      $userdata = NULL;
    }
    return $userdata;
  }

  /**
   * {@inheritdoc}
   */
  public function setUserdata($u, $key, $value) {
    // This assumes that the lookup is complete.
    $uid = $this->forageForUid($u);
    if ($uid) {
      $this->userData->set('yse_userdata', $uid, $key, $value);
      $stored = $this->getUserdata($uid, $key);
      return $stored;
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getUserdata($u, $key = NULL) {
    // This assumes that the lookup is complete.
    $uid = $this->forageForUid($u);
    if ($uid) {
      $gotten = $this->userData->get('yse_userdata', $uid, $key);
      if (!empty($gotten)) {
        return $gotten;
      }
      else {
        return NULL;
      }
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function isUserdataLoaded($plugin_id) {
    if ($plugin = $this->getYseUserdataPlugin($plugin_id)) {
      return $plugin->isUserdataLoaded();
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function loadUserdata($plugin_id, $userdata) {
    if ($plugin = $this->getYseUserdataPlugin($plugin_id)) {
      return $plugin->loadUserdata($userdata);
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function loadUserdataFromCache($plugin_id) {
    if ($plugin = $this->getYseUserdataPlugin($plugin_id)) {
      return $plugin->loadUserdataFromCache();
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function saveUserdataToCache($plugin_id, array $tags = []) {
    if ($plugin = $this->getYseUserdataPlugin($plugin_id)) {
      return $plugin->saveUserdataToCache($tags);
    }
    return FALSE;
  }

  /**
   * Finds the ID of a Drupal user.
   *
   * @param mixed $u
   *   A user, a user ID or a NetID.
   *
   * @return int|string|null
   *   The user ID, or NULL if there is no such user.
   */
  protected function forageForUid($u) {
    $uid = NULL;

    if (empty($u)) {
      return NULL;
    }
    elseif ($u instanceof UserInterface) {
      $uid = $u->id();
    }
    elseif (is_numeric($u) && User::load($u)) {
      $uid = $u;
    }
    elseif (is_numeric($u) && strlen((string) $u) === 8) {
      $this->logger->error('YSE Userdata: UPI submitted. Acceptable values are netID, drupal userid, or User object.');
    }
    elseif (is_string($u) && \Drupal::hasService('cas.user_manager')) {
      // Assume it is a lookupkey.
      $cas_usermgr = \Drupal::service('cas.user_manager');
      $cas_useruid = $cas_usermgr->getUidForCasUsername($u);
      $uid = $cas_useruid ?: NULL;
    }
    return $uid;
  }

}
