<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Yaml\Yaml;

/**
 * The default texts reach sites without texts_sync (ICMS-865).
 *
 * Sites from before the starterkit enabled texts_sync never got new default
 * texts, and the frontend had created the missing ones in the default language
 * with the English default. The site here is German first, with English and
 * French, and has no texts_sync.
 */
#[Group('icms_core_logic')]
#[RunTestsInSeparateProcesses]
class DefaultTextsWithoutTextsSyncTest extends EntityKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'language',
    'content_translation',
    'locale',
    'options',
    'texts',
    'icms_core_logic_texts_test_logic',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('texts');
    $this->installSchema('locale', ['locales_source', 'locales_target', 'locales_location']);
    $this->installConfig(['language']);
    foreach (['de', 'fr'] as $langcode) {
      ConfigurableLanguage::createFromLangcode($langcode)->save();
    }
    $this->config('system.site')->set('langcode', 'de')->set('default_langcode', 'de')->save();
    $this->container->get('kernel')->rebuildContainer();
    $this->assertSame('de', $this->container->get('language_manager')->getDefaultLanguage()->getId());
    $this->assertFalse($this->container->get('module_handler')->moduleExists('texts_sync'));
    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';
  }

  /**
   * The update imports every shipped text in every language and says so.
   */
  public function testUpdateImportsEveryTextInEveryLanguage(): void {
    $message = icms_core_logic_update_108019();

    $this->assertStringStartsWith('Default texts of icms_core_logic: created ', $message);
    $texts = $this->loadTexts();
    foreach ($this->shippedTexts() as $id => $translations) {
      foreach (['de', 'en', 'fr'] as $langcode) {
        $this->assertSame($translations[$langcode], $texts[$id][$langcode] ?? NULL, "$id in $langcode.");
      }
    }
  }

  /**
   * Texts the frontend created are completed, edited translations stay.
   */
  public function testUpdateCompletesFrontendTextsAndKeepsEditedOnes(): void {
    // What the frontend creates for a missing text on a German page. Older
    // versions of the texts module did so for every visitor.
    $this->config('texts.settings')->set('require_edit_permission_for_create', FALSE)->save();
    $translator = $this->container->get('texts.translator');
    $translator->trans('nav_aria_label', [], ['context' => 'anchor_navigation', 'default_translation' => 'Anchor navigation']);
    $translator->trans('editor_empty', [], ['context' => 'anchor_navigation', 'default_translation' => 'Add anchor blocks to fill this navigation']);
    $translator->trans('clear_filter', [], ['context' => 'listing', 'default_translation' => 'Clear']);
    $storage = $this->container->get('entity_type.manager')->getStorage('texts');
    $this->assertSame('de', $storage->loadByKey('nav_aria_label', 'anchor_navigation')->language()->getId(), 'Precondition: created in the default language.');
    // An editor changed one text in German, and kept another one in English
    // on purpose.
    $edited = $storage->loadByKey('editor_empty', 'anchor_navigation');
    $edited->setTranslationText('Anker hinzufügen')->set('changed', $edited->get('created')->value + 60)->save();
    $english = $storage->loadByKey('clear_filter', 'listing');
    $english->set('changed', $english->get('created')->value + 60)->save();

    $message = icms_core_logic_update_108019();

    $this->assertStringContainsString('corrected 1 English fallbacks', $message);
    $texts = $this->loadTexts();
    $this->assertSame(['de' => 'Ankernavigation', 'en' => 'Anchor navigation', 'fr' => 'Navigation par ancres'], $texts['anchor_navigation.nav_aria_label'], 'The English fallback is corrected, the other languages are added.');
    $this->assertSame('Anker hinzufügen', $texts['anchor_navigation.editor_empty']['de'], 'An edited translation stays.');
    $this->assertSame('Ajoutez des blocs d\'ancre pour remplir cette navigation', $texts['anchor_navigation.editor_empty']['fr']);
    $this->assertSame('Clear', $texts['listing.clear_filter']['de'], 'An English text an editor saved stays.');

    // A second run changes nothing.
    $before = $this->loadTexts();
    $this->assertStringContainsString('created 0, added 0 translations, corrected 0 English fallbacks', icms_core_logic_update_108019());
    $this->assertSame($before, $this->loadTexts());
  }

  /**
   * The other logic modules take part.
   */
  public function testUpdateRunsTheImportOfEveryLogicModule(): void {
    icms_core_logic_update_108019();

    $this->assertSame('Beispiel', $this->loadTexts()['texts_test.example']['de']);
  }

  /**
   * The shipped core texts, keyed by "context.key".
   *
   * @return array<string, array<string, string>>
   *   The default translations by language.
   */
  protected function shippedTexts(): array {
    $texts = [];
    foreach (glob(dirname(__DIR__, 3) . '/texts/*.yml') as $file) {
      foreach (Yaml::parseFile($file) as $key => $text) {
        $texts["{$text['context']}.$key"] = $text['default'];
      }
    }
    return $texts;
  }

  /**
   * The translations of every text, keyed by "context.key" and language.
   *
   * @return array<string, array<string, string>>
   *   The translations.
   */
  protected function loadTexts(): array {
    $texts = [];
    $storage = $this->container->get('entity_type.manager')->getStorage('texts');
    $storage->resetCache();
    foreach ($storage->loadMultiple() as $text) {
      foreach ($text->getTranslationLanguages() as $langcode => $language) {
        $texts[$text->get('context')->value . '.' . $text->get('key')->value][$langcode] = $text->getTranslation($langcode)->getTranslationText();
      }
      ksort($texts[$text->get('context')->value . '.' . $text->get('key')->value]);
    }
    return $texts;
  }

}
