<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\Core\Language\LanguageInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\node\Traits\ContentTypeCreationTrait;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\NodeInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the language-aware node selection handler.
 *
 * Teasers and cards must not link across the language boundary: only pages
 * that exist in the language being edited may be referenced (ICMS-594).
 */
#[Group('icms_core_logic')]
class LanguageAwareNodeSelectionTest extends KernelTestBase {

  use ContentTypeCreationTrait;
  use NodeCreationTrait;
  use UserCreationTrait;

  /**
   * The languages an ICMS site is set up with.
   */
  protected const LANGCODES = ['en', 'de', 'fr', 'it'];

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'node',
    'language',
    'file',
    'entity_reference_revisions',
    'paragraphs',
    'paragraphs_blokkli',
    'icms_core_logic',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'filter', 'node', 'language']);

    // 'en' is the default language and already exists.
    foreach (array_slice(self::LANGCODES, 1) as $langcode) {
      ConfigurableLanguage::createFromLangcode($langcode)->save();
    }

    $this->createContentType(['type' => 'page']);
    $this->setUpCurrentUser([], ['access content'], TRUE);
  }

  /**
   * Every language only offers its own pages, empty languages offer none.
   */
  public function testOnlyCurrentLanguageIsReferenceable(): void {
    $german = $this->createPage('Deutsche Seite', 'de');
    $english = $this->createPage('English page', 'en');
    $undefined = $this->createPage('Ohne Sprache', LanguageInterface::LANGCODE_NOT_SPECIFIED);
    $inapplicable = $this->createPage('Ohne Inhalt', LanguageInterface::LANGCODE_NOT_APPLICABLE);

    $translated = $this->createPage('Zweisprachige Seite', 'de');
    $translated->addTranslation('en', ['title' => 'Bilingual page'])->save();

    // The pages without a language belong to no language in particular, so
    // they stay selectable everywhere — including in the two languages that
    // have no content of their own at all.
    $languageless = [$undefined, $inapplicable];

    $this->assertOfferedPerLanguage([
      'de' => [$german, $translated, ...$languageless],
      'en' => [$english, $translated, ...$languageless],
      'fr' => $languageless,
      'it' => $languageless,
    ]);
  }

  /**
   * A page shows up in a language as soon as it is translated into it.
   */
  public function testTranslationMakesPageSelectable(): void {
    $page = $this->createPage('Deutsche Seite', 'de');

    $this->assertOfferedPerLanguage([
      'de' => [$page],
      'en' => [],
      'fr' => [],
      'it' => [],
    ]);

    $page->addTranslation('fr', ['title' => 'Page française'])->save();

    $this->assertOfferedPerLanguage([
      'de' => [$page],
      'en' => [],
      'fr' => [$page],
      'it' => [],
    ]);
  }

  /**
   * The title is matched on the translation of the current language.
   */
  public function testMatchesTheTitleOfTheCurrentLanguage(): void {
    $translated = $this->createPage('Zweisprachige Seite', 'de');
    $translated->addTranslation('en', ['title' => 'Bilingual page'])->save();

    $this->setContentLanguage('en');
    $this->assertSame([], $this->getMatches('Zweisprachige'), 'The German title does not match in English.');
    $this->assertSame([(int) $translated->id()], $this->getMatches('Bilingual'));

    $this->setContentLanguage('de');
    $this->assertSame([], $this->getMatches('Bilingual'), 'The English title does not match in German.');
    $this->assertSame([(int) $translated->id()], $this->getMatches('Zweisprachige'));
  }

  /**
   * Creates a published page in the given language.
   */
  protected function createPage(string $title, string $langcode): NodeInterface {
    return $this->createNode([
      'type' => 'page',
      'title' => $title,
      'langcode' => $langcode,
      'status' => NodeInterface::PUBLISHED,
    ]);
  }

  /**
   * Makes the given language the current content language.
   */
  protected function setContentLanguage(string $langcode): void {
    $this->container->get('language.default')->set(ConfigurableLanguage::load($langcode));
    $this->container->get('language_manager')->reset();
  }

  /**
   * Asserts exactly which pages the handler offers, in every language.
   *
   * @param array<string, \Drupal\node\NodeInterface[]> $expected
   *   The pages the handler must offer, keyed by langcode. Every configured
   *   language has to be listed, so that a language nothing was created in is
   *   asserted to offer nothing rather than being forgotten.
   */
  protected function assertOfferedPerLanguage(array $expected): void {
    $covered = array_keys($expected);
    sort($covered);
    $langcodes = self::LANGCODES;
    sort($langcodes);
    $this->assertSame($langcodes, $covered, 'Every language is covered.');

    foreach ($expected as $langcode => $nodes) {
      $ids = array_map(static fn (NodeInterface $node): int => (int) $node->id(), $nodes);
      sort($ids);

      $this->setContentLanguage($langcode);
      $this->assertSame($ids, $this->getMatches(), "The pages offered in '$langcode'.");
    }
  }

  /**
   * Returns the node IDs the handler offers for a search string.
   *
   * @param string|null $match
   *   The string typed into the autocomplete, or NULL for no filtering.
   *
   * @return int[]
   *   The matching node IDs.
   */
  protected function getMatches(?string $match = NULL): array {
    /** @var \Drupal\Core\Entity\EntityReferenceSelection\SelectionInterface $handler */
    $handler = $this->container->get('plugin.manager.entity_reference_selection')->getInstance([
      'target_type' => 'node',
      'handler' => 'icms_language:node',
      'handler_settings' => ['target_bundles' => ['page' => 'page']],
    ]);

    $ids = [];
    foreach ($handler->getReferenceableEntities($match) as $entities) {
      foreach (array_keys($entities) as $id) {
        $ids[] = (int) $id;
      }
    }
    sort($ids);

    return $ids;
  }

}
