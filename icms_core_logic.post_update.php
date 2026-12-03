<?php

/**
 * @file
 * Post update functions for ICMS core.
 */

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Set the default scheduling state on content already scheduled (ICMS-786).
 *
 * Content scheduled before scheduler_content_moderation_integration has no
 * state, which the module needs. It gets the default state the entity form
 * preselects, where the workflow has that transition; Scheduler skips the
 * rest with a warning. The existing revision is saved, without a new one.
 */
function icms_core_logic_post_update_scheduler_default_states(array &$sandbox): ?string {
  if (!\Drupal::moduleHandler()->moduleExists('scheduler_content_moderation_integration')) {
    return (string) new TranslatableMarkup('scheduler_content_moderation_integration is not installed: no scheduling states to set.');
  }
  $moderation_information = \Drupal::service('content_moderation.moderation_information');
  $entity_type_manager = \Drupal::entityTypeManager();

  if (!isset($sandbox['items'])) {
    // Revision IDs of the latest revisions with a date, per entity type.
    $sandbox['items'] = [];
    foreach (array_keys(\Drupal::service('scheduler.manager')->getPlugins()) as $entity_type_id) {
      $entity_type = $entity_type_manager->getDefinition($entity_type_id);
      if (!$entity_type->isRevisionable() || !$moderation_information->canModerateEntitiesOfEntityType($entity_type)) {
        continue;
      }
      $query = $entity_type_manager->getStorage($entity_type_id)->getQuery()->accessCheck(FALSE)->latestRevision();
      $dates = $query->orConditionGroup()->exists('publish_on')->exists('unpublish_on');
      foreach (array_keys($query->condition($dates)->execute()) as $revision_id) {
        $sandbox['items'][] = [$entity_type_id, $revision_id];
      }
    }
    $sandbox['total'] = count($sandbox['items']);
    $sandbox['updated'] = 0;
  }

  $defaults = icms_core_logic_scheduler_default_states();
  foreach (array_splice($sandbox['items'], 0, 50) as [$entity_type_id, $revision_id]) {
    /** @var \Drupal\Core\Entity\RevisionableStorageInterface $storage */
    $storage = $entity_type_manager->getStorage($entity_type_id);
    /** @var \Drupal\Core\Entity\ContentEntityInterface|null $revision */
    $revision = $storage->loadRevision($revision_id);
    $workflow = $revision ? $moderation_information->getWorkflowForEntity($revision) : NULL;
    if (!$revision || !$workflow) {
      continue;
    }
    $type = $workflow->getTypePlugin();
    $changed = FALSE;
    foreach (array_keys($revision->getTranslationLanguages()) as $langcode) {
      $translation = $revision->getTranslation($langcode);
      $from = $translation->get('moderation_state')->value;
      foreach (['publish' => 'publish_state', 'unpublish' => 'unpublish_state'] as $process => $field_name) {
        if ($translation->get($process . '_on')->isEmpty()) {
          continue;
        }
        $state = icms_core_logic_scheduler_state($translation, $field_name);
        if (!$state && $from && $type->hasTransitionFromStateToState($from, $defaults[$field_name])) {
          $state = $defaults[$field_name];
          $translation->set($field_name, $state);
          $changed = TRUE;
        }
        // Unpublishing follows a scheduled publishing, as in SCMI's validation.
        $from = $state ?? $from;
      }
    }
    if ($changed) {
      $revision->setNewRevision(FALSE);
      $revision->setSyncing(TRUE);
      $revision->save();
      $sandbox['updated']++;
    }
  }
  foreach (array_keys(\Drupal::service('scheduler.manager')->getPlugins()) as $entity_type_id) {
    $entity_type_manager->getStorage($entity_type_id)->resetCache();
  }

  $sandbox['#finished'] = $sandbox['total'] ? 1 - count($sandbox['items']) / $sandbox['total'] : 1;
  if ($sandbox['#finished'] < 1) {
    return NULL;
  }
  return (string) new TranslatableMarkup('Set the default scheduling state on @count of @total scheduled items.', [
    '@count' => $sandbox['updated'],
    '@total' => $sandbox['total'],
  ]);
}
