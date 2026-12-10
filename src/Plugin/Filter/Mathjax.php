<?php

namespace Drupal\stanford_profile_helper\Plugin\Filter;

use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\filter\FilterProcessResult;
use Drupal\mathjax\Plugin\Filter\MathjaxFilter;

/**
 * Overrides the Mathjax filter to prevent an unwanted div from the markup.
 */
class Mathjax extends MathjaxFilter implements ContainerFactoryPluginInterface {

  /**
   * {@inheritdoc}
   */
  public function process($text, $langcode) {
    $result = new FilterProcessResult($text);
    $config_type = $this->configFactory->get('mathjax.settings')
      ->get('config_type');
    if ($config_type == 0 && preg_match('/((\$\$.*\$\$)|(\\\(.*\\\))|(\\\[.*\\\]))/', $text)) {
      $result->setAttachments(['library' => ['mathjax/source']]);
    }
    return $result;
  }

}
