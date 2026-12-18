<?php

declare(strict_types=1);

namespace Drupal\icms_core_logic\Linkit;

use Drupal\linkit\Plugin\Linkit\Matcher\NodeMatcher;
use Drupal\linkit\Suggestion\SuggestionCollection;

/**
 * Applies the node matcher's result limit per content type (ICMS-867).
 *
 * Linkit sorts the matches of all content types by title and cuts them at
 * the limit, so a type with many matches (e.g. events) fills every slot and
 * pages can no longer be found. With "Group by bundle" on, each content type
 * gets its own query and limit, so every matching type shows up in its group.
 * Content types added later are included as long as the matcher allows all.
 *
 * @see icms_core_logic_linkit_matcher_alter()
 */
class BundleLimitNodeMatcher extends NodeMatcher {

  /**
   * {@inheritdoc}
   */
  public function execute($string) {
    if (empty($this->configuration['group_by_bundle']) || empty($this->configuration['limit'])) {
      return parent::execute($string);
    }

    $configuration = $this->configuration;
    $bundles = array_keys(array_filter($configuration['bundles'] ?? []))
      ?: array_keys($this->entityTypeBundleInfo->getBundleInfo($this->targetType));
    $suggestions = new SuggestionCollection();
    try {
      foreach ($bundles as $bundle) {
        $this->configuration['bundles'] = [$bundle => $bundle];
        $suggestions->addSuggestions(parent::execute($string));
      }
    }
    finally {
      $this->configuration = $configuration;
    }
    return $suggestions;
  }

}
