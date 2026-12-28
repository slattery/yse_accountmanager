<?php

declare(strict_types=1);

namespace Drupal\yse_userdata;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\user\UserDataInterface;
use Drupal\yse_userdata\Plugin\YseUserdataPluginManager;
use Psr\Log\LoggerInterface;

/**
 * A service class to provide file userdata.
 */
class YseUserdataManager implements YseUserdataManagerInterface {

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
   * The config factory service.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The cache service.
   *
   * @var \Drupal\Core\Cache\CacheBackendInterface
   */
  protected $cache;

  /**
   * The array of YseUserdata objects currently in use.
   *
   * @var \Drupal\yse_userdata\YseUserdataInterface[]
   */
  protected $lookupkeys = [];

  /**
   * The user data service.
   *
   * @var \Drupal\user\UserDataInterface
   */
  protected $userData;

  /**
   * Constructs a YseUserdataManager object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\yse_userdata\Plugin\YseUserdataPluginManager $plugin_manager
   *   The YseUserdata plugin manager.
   * @param \Psr\Log\LoggerInterface $logger_interface
   *   The yse_userdata logger.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache_service
   *   The cache service.
   * @param \Drupal\user\UserDataInterface $user_data
   *   The user data service.
   */
  public function __construct(ConfigFactoryInterface $config_factory, YseUserdataPluginManager $plugin_manager, LoggerInterface $logger_interface, CacheBackendInterface $cache_service, UserDataInterface $user_data) {
    $this->pluginManager = $plugin_manager;
    $this->configFactory = $config_factory;
    $this->logger = $logger_interface;
    $this->cache = $cache_service;
    $this->userData = $user_data;
  }

  /**
   * {@inheritdoc}
   */
  public function has($lookupkey) {
    return isset($this->lookupkeys[$lookupkey]);
  }

  /**
   * {@inheritdoc}
   */
  public function lookupkey($lookupkey) {
    if (empty($lookupkey)) {
      return NULL;
    }
    if (!isset($this->lookupkeys[$lookupkey])) {
      // A number of 8 digits is a UPI.
      $netid = is_numeric($lookupkey) && strlen((string) $lookupkey) === 8 ? NULL : $lookupkey;
      $this->lookupkeys[$lookupkey] = new YseUserdata($this->pluginManager, $this->logger, $lookupkey, $netid, $this->userData);
    }
    return $this->lookupkeys[$lookupkey];
  }

  /**
   * {@inheritdoc}
   */
  public function deleteCachedUserdata($lookupkey) {
    // The plugins store NetIDs in lowercase.
    $lookupkey = strtolower((string) $lookupkey);
    foreach (array_keys($this->pluginManager->getDefinitions()) as $plugin_id) {
      $this->cache->delete("hash:{$plugin_id}:{$lookupkey}");
    }
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function release($lookupkey) {
    if (isset($this->lookupkeys[$lookupkey])) {
      unset($this->lookupkeys[$lookupkey]);
      return TRUE;
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function count() {
    return count($this->lookupkeys);
  }

}
