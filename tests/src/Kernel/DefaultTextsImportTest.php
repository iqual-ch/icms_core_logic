<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Yaml\Yaml;

/**
 * Icms_core_logic_import_default_texts() imports every shipped text once.
 *
 * The texts files hold each text in English, German, French and Italian. The
 * import runs on install and in update hooks, so it must create what is
 * missing in every enabled language and change nothing on a second run.
 */
#[Group('icms_core_logic')]
#[RunTestsInSeparateProcesses]
class DefaultTextsImportTest extends EntityKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'language',
    'content_translation',
    'locale',
    'options',
    'texts',
    'texts_sync',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('texts');
    foreach (['de', 'fr', 'it'] as $langcode) {
      ConfigurableLanguage::createFromLangcode($langcode)->save();
    }
    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';
  }

  /**
   * The shipped texts, keyed by context and key.
   *
   * @return array<string, array<string, string>>
   *   The default translations by "context.key".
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
   * Every text of every shipped file exists, translated in all four languages.
   */
  public function testEveryShippedTextIsImportedInEveryLanguage(): void {
    $shipped = $this->shippedTexts();
    $this->assertGreaterThan(30, count($shipped), 'The texts files hold the core texts.');
    $this->assertSame(0, $this->textCount());

    icms_core_logic_import_default_texts();

    $this->assertSame(count($shipped), $this->textCount(), 'One text per shipped key and context.');
    $texts = $this->loadTexts();
    foreach ($shipped as $id => $translations) {
      $this->assertArrayHasKey($id, $texts, "$id is imported.");
      $this->assertSame(['de', 'en', 'fr', 'it'], $this->sorted(array_keys($translations)), "$id ships all four languages.");
      foreach ($translations as $langcode => $expected) {
        $this->assertTrue($texts[$id]->hasTranslation($langcode), "$id has $langcode.");
        $this->assertSame($expected, $texts[$id]->getTranslation($langcode)->getTranslationText(), "$id in $langcode.");
      }
    }
  }

  /**
   * A second run creates nothing and touches nothing.
   */
  public function testSecondRunChangesNothing(): void {
    icms_core_logic_import_default_texts();
    $before = $this->snapshot();
    $this->assertNotEmpty($before);

    icms_core_logic_import_default_texts();

    $this->assertSame($before, $this->snapshot());
  }

  /**
   * The number of text entities.
   */
  protected function textCount(): int {
    return (int) $this->container->get('entity_type.manager')->getStorage('texts')->getQuery()->accessCheck(FALSE)->count()->execute();
  }

  /**
   * All texts by "context.key".
   *
   * @return \Drupal\texts\TextsInterface[]
   *   The texts.
   */
  protected function loadTexts(): array {
    $texts = [];
    $storage = $this->container->get('entity_type.manager')->getStorage('texts');
    $storage->resetCache();
    foreach ($storage->loadMultiple() as $text) {
      $texts[$text->get('context')->value . '.' . $text->get('key')->value] = $text;
    }
    return $texts;
  }

  /**
   * The id, revision and translated text of every text.
   */
  protected function snapshot(): array {
    $snapshot = [];
    foreach ($this->loadTexts() as $id => $text) {
      $snapshot[$id] = ['id' => $text->id(), 'revision' => $text->getRevisionId()];
      foreach ($text->getTranslationLanguages() as $langcode => $language) {
        $snapshot[$id][$langcode] = $text->getTranslation($langcode)->getTranslationText();
      }
    }
    ksort($snapshot);
    return $snapshot;
  }

  /**
   * Sorts a list of strings.
   *
   * @param string[] $values
   *   The values.
   *
   * @return string[]
   *   The sorted values.
   */
  protected function sorted(array $values): array {
    sort($values);
    return $values;
  }

}
