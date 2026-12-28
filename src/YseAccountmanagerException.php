<?php

declare(strict_types=1);

namespace Drupal\yse_accountmanager;

/**
 * Exception thrown on failures.
 */
class YseAccountmanagerException extends \Exception {

  /**
   * Constructs a YseAccountmanagerException object.
   */
  public function __construct($message, $plugin_id = NULL, $method = NULL, ?\Throwable $previous = NULL) {
    $msg = $message;
    $msg .= $plugin_id ? " (plugin: {$plugin_id})" : "";
    $msg .= $method ? " (method: {$method})" : "";
    parent::__construct($msg, 0, $previous);
  }

}
