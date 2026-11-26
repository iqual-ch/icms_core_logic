<?php

namespace Drupal\icms_core_logic\Plugin\EntityReferenceSelection;

use Drupal\Core\Entity\Attribute\EntityReferenceSelection;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\node\Plugin\EntityReferenceSelection\NodeSelection;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Node selection restricted to the current content language.
 *
 * Core's node selection handler ignores language entirely: it matches the
 * title of any translation and only translates the *label* it renders. On a
 * multilingual site that lets an editor reference a page that does not exist
 * in the language being edited.
 *
 * This handler only returns nodes that have a translation in the current
 * content language, matched against that translation's title. Nodes without a
 * language ("not specified"/"not applicable") stay selectable, otherwise the
 * handler would hide content on sites that never assigned a language.
 */
#[EntityReferenceSelection(
  id: "icms_language:node",
  label: new TranslatableMarkup("Content in the current language"),
  entity_types: ["node"],
  group: "icms_language",
  weight: 1
)]
class LanguageAwareNodeSelection extends NodeSelection {

  /**
   * The language manager service.
   *
   * @var \Drupal\Core\Language\LanguageManagerInterface
   */
  protected LanguageManagerInterface $languageManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    /** @var static $instance */
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->languageManager = $container->get('language_manager');

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function buildEntityQuery($match = NULL, $match_operator = 'CONTAINS') {
    $query = parent::buildEntityQuery($match, $match_operator);

    // The parent conditions and this one share the same joined data table, so
    // the title is matched on the row of the language being edited, not on any
    // translation of it.
    $query->condition('langcode', $this->getSelectableLangcodes(), 'IN');

    return $query;
  }

  /**
   * Returns the langcodes a reference may point at.
   *
   * @return string[]
   *   The current content language plus the two language-less codes.
   */
  protected function getSelectableLangcodes(): array {
    return [
      $this->languageManager->getCurrentLanguage(LanguageInterface::TYPE_CONTENT)->getId(),
      LanguageInterface::LANGCODE_NOT_SPECIFIED,
      LanguageInterface::LANGCODE_NOT_APPLICABLE,
    ];
  }

}
