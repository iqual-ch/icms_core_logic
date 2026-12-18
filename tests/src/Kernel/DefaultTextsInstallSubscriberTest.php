<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\Core\Config\ConfigEvents;
use Drupal\Core\Config\ConfigImporter;
use Drupal\Core\Config\ConfigImporterEvent;
use Drupal\icms_core_logic\DefaultTexts;
use Drupal\icms_core_logic\EventSubscriber\DefaultTextsInstallSubscriber;
use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * An install from existing config ends with the default texts (ICMS-1097).
 *
 * The installer enables the logic modules before texts_sync and before the
 * languages exist. The test follows that order.
 */
#[Group('icms_core_logic')]
#[RunTestsInSeparateProcesses]
class DefaultTextsInstallSubscriberTest extends EntityKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'language',
    'content_translation',
    'locale',
    'options',
    'icms_core_logic_texts_test_logic',
  ];

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    unset($GLOBALS['install_state']);
    parent::tearDown();
  }

  /**
   * The texts are imported in every language once the config import is done.
   */
  public function testTextsAreImportedAtTheEndOfTheInstall(): void {
    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';
    // What hook_install() does, too early: texts_sync is missing.
    icms_core_logic_import_default_texts();
    $this->finishModulesAndLanguages();
    $this->assertSame([], $this->loadTexts());

    $GLOBALS['install_state'] = ['installation_finished' => FALSE];
    $this->dispatchImport(TRUE);
    $this->assertSame([], $this->loadTexts(), 'Nothing is imported while the config import has work left.');

    $this->dispatchImport(FALSE);

    $texts = $this->loadTexts();
    $this->assertSame('Hoppla!', $texts['error.title']['de']);
    $this->assertSame('Oups !', $texts['error.title']['fr']);
    $this->assertSame('Ops!', $texts['error.title']['it']);
    $this->assertSame('Beispiel', $texts['texts_test.example']['de'], 'Other logic modules take part.');
  }

  /**
   * A config import on an installed site brings back no texts.
   */
  public function testInstalledSiteIsLeftAlone(): void {
    $this->finishModulesAndLanguages();

    $this->dispatchImport(FALSE);

    $this->assertSame([], $this->loadTexts());
  }

  /**
   * Enables the texts modules and creates the languages.
   */
  protected function finishModulesAndLanguages(): void {
    $this->enableModules(['texts', 'texts_sync']);
    $this->installEntitySchema('texts');
    foreach (['de', 'fr', 'it'] as $langcode) {
      ConfigurableLanguage::createFromLangcode($langcode)->save();
    }
  }

  /**
   * Passes a config import event to the subscriber.
   *
   * @param bool $unprocessed_changes
   *   Whether the import still has changes to process.
   */
  protected function dispatchImport(bool $unprocessed_changes): void {
    $importer = $this->createMock(ConfigImporter::class);
    $importer->method('hasUnprocessedConfigurationChanges')->willReturn($unprocessed_changes);
    $subscriber = new DefaultTextsInstallSubscriber($this->container->get('class_resolver')->getInstanceFromDefinition(DefaultTexts::class));
    $this->assertSame([['onConfigImport', -100]], $subscriber::getSubscribedEvents()[ConfigEvents::IMPORT]);
    $subscriber->onConfigImport(new ConfigImporterEvent($importer));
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
    }
    return $texts;
  }

}
