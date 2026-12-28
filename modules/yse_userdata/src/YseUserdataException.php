<?php

declare(strict_types=1);

namespace Drupal\yse_userdata;

/**
 * Exception thrown on failures.
 */
class YseUserdataException extends \Exception {

  /**
   * Constructs a YseUserdataException object.
   */
  public function __construct($message, $plugin_id = NULL, $method = NULL, ?\Throwable $previous = NULL) {
    $msg = $message;
    $msg .= $plugin_id ? " (plugin: {$plugin_id})" : "";
    $msg .= $method ? " (method: {$method})" : "";
    parent::__construct($msg, 0, $previous);
  }

}
