<?php

/**
 * @file
 * Post update functions for Stanford Canvas.
 */

use Drupal\pathauto\PathautoState;

/**
 * Generate automatic URL aliases for Canvas pages without an alias.
 */
function stanford_canvas_post_update_pathauto_aliases(array &$sandbox): void {
  if (!\Drupal::moduleHandler()->moduleExists('pathauto')) {
    return;
  }
  // Canvas unchecked "Generate automatic URL alias" on every save, so these
  // pages never had a choice.
  // @see \Drupal\stanford_canvas\Hook\StanfordCanvasHooks
  $storage = \Drupal::entityTypeManager()->getStorage('canvas_page');
  $alias_manager = \Drupal::service('path_alias.manager');
  foreach ($storage->loadMultiple() as $page) {
    $internal_path = '/' . $page->toUrl()->getInternalPath();
    if ($alias_manager->getAliasByPath($internal_path, $page->language()->getId()) !== $internal_path) {
      continue;
    }
    $page->get('path')->pathauto = PathautoState::CREATE;
    $page->save();
  }
}
