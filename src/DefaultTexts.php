<?php

declare(strict_types=1);

namespace Drupal\icms_core_logic;

use Drupal\Component\Gettext\PoItem;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Installer\InstallerKernel;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\texts\TextsInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Imports the default texts that ICMS packages ship in their texts/ folder.
 *
 * Core and every bundle logic module import their texts through this class,
 * on install and in update hooks. It needs only the texts module: texts_sync
 * is a drush import/export tool that older sites never enabled (ICMS-865).
 *
 * The import completes the texts and never changes what an editor wrote:
 * - A missing text is created in every enabled language.
 * - A missing translation of an existing text is added. The frontend creates
 *   a missing text on its first request, in the default language only.
 * - A translation that still holds the English default in another language
 *   gets the shipped translation, if nobody edited it since it was created.
 *   That is what the frontend creates on a non-English site.
 */
final class DefaultTexts implements ContainerInjectionInterface {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private LanguageManagerInterface $languageManager,
    private ModuleHandlerInterface $moduleHandler,
    private ModuleExtensionList $moduleExtensionList,
    private LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('entity_type.manager'),
      $container->get('language_manager'),
      $container->get('module_handler'),
      $container->get('extension.list.module'),
      $container->get('logger.factory'),
    );
  }

  /**
   * Imports the default texts of a module.
   *
   * Imports texts/texts.yml, then every other texts/*.yml: a texts file is
   * keyed by text key, so a key used in two contexts needs a second file.
   *
   * @param string $module
   *   The module that ships the texts.
   *
   * @return array{created: int, translated: int, corrected: int, kept: int}|null
   *   The number of texts created, translations added, English fallbacks
   *   corrected and texts kept unchanged, or NULL when nothing was imported.
   *
   * @throws \RuntimeException
   *   When a texts file is invalid or a text cannot be imported.
   */
  public function import(string $module): ?array {
    $logger = $this->loggerFactory->get($module);

    if (!$this->moduleHandler->moduleExists('texts')) {
      // Expected early in an install from existing config, which imports the
      // texts again at its end (DefaultTextsInstallSubscriber).
      $level = InstallerKernel::installationAttempted() ? 'notice' : 'warning';
      $logger->log($level, 'Skipped the default texts import because the texts module is not enabled.');
      return NULL;
    }

    $texts_dir = DRUPAL_ROOT . '/' . $this->moduleExtensionList->getPath($module) . '/texts';
    $main_file = $texts_dir . '/texts.yml';
    if (!is_readable($main_file)) {
      $logger->warning('Skipped the default texts import because the file was not found or not readable: @path', ['@path' => $main_file]);
      return NULL;
    }

    $langcodes = array_keys($this->languageManager->getLanguages(LanguageInterface::STATE_CONFIGURABLE));
    $total = ['created' => 0, 'translated' => 0, 'corrected' => 0, 'kept' => 0];
    foreach (array_unique(array_merge([$main_file], glob($texts_dir . '/*.yml') ?: [])) as $file) {
      $data = Yaml::parseFile($file);
      // A bundle without default texts yet ships an empty file.
      if ($data === NULL || $data === []) {
        continue;
      }
      if (!is_array($data)) {
        throw new \RuntimeException(sprintf('The default texts file is invalid: %s', $file));
      }

      $stats = ['created' => 0, 'translated' => 0, 'corrected' => 0, 'kept' => 0];
      $errors = [];
      foreach ($data as $key => $text) {
        try {
          $this->importText((string) $key, $text, $langcodes, $stats);
        }
        catch (\Exception $e) {
          $errors[] = sprintf('Failed to import "%s": %s', $key, $e->getMessage());
        }
      }

      $logger->notice('Imported default texts from @file. Created: @created, translations added: @translated, English fallbacks corrected: @corrected, kept unchanged: @kept.', [
        '@file' => basename($file),
        '@created' => $stats['created'],
        '@translated' => $stats['translated'],
        '@corrected' => $stats['corrected'],
        '@kept' => $stats['kept'],
      ]);
      if ($errors) {
        throw new \RuntimeException(sprintf('Failed to import %d default texts from %s: %s', count($errors), basename($file), implode(' ', $errors)));
      }
      foreach ($stats as $name => $count) {
        $total[$name] += $count;
      }
    }

    return $total;
  }

  /**
   * Calls the default texts import of every enabled logic module.
   *
   * Every enabled *_logic module with a MODULE_import_default_texts() function
   * in its .install file takes part, icms_core_logic first: an existing text
   * keeps its translations, like when a bundle is added to a site.
   *
   * @return string[]
   *   A message per module whose import function returns its statistics.
   */
  public function importAll(): array {
    $modules = array_filter(
      array_keys($this->moduleHandler->getModuleList()),
      fn (string $module): bool => str_ends_with($module, '_logic'),
    );
    $messages = [];
    foreach (array_unique(['icms_core_logic', ...$modules]) as $module) {
      $this->moduleHandler->loadInclude($module, 'install');
      $function = $module . '_import_default_texts';
      if (function_exists($function)) {
        $messages[] = self::summary($module, $function());
      }
    }
    return $messages;
  }

  /**
   * Describes the result of an import, for update hooks.
   *
   * @param string $module
   *   The module whose texts were imported.
   * @param mixed $stats
   *   The return value of import().
   */
  public static function summary(string $module, mixed $stats): string {
    if (!is_array($stats)) {
      return (string) new TranslatableMarkup('Did not import the default texts of @module, see the log.', ['@module' => $module]);
    }
    return (string) new TranslatableMarkup('Default texts of @module: created @created, added @translated translations, corrected @corrected English fallbacks, kept @kept unchanged.', [
      '@module' => $module,
      '@created' => $stats['created'] ?? 0,
      '@translated' => $stats['translated'] ?? 0,
      '@corrected' => $stats['corrected'] ?? 0,
      '@kept' => $stats['kept'] ?? 0,
    ]);
  }

  /**
   * Creates or completes one text.
   *
   * @param string $key
   *   The text key.
   * @param mixed $text
   *   The text from the texts file.
   * @param string[] $langcodes
   *   The languages that can hold translations.
   * @param array<string, int> $stats
   *   The statistics to update.
   */
  private function importText(string $key, mixed $text, array $langcodes, array &$stats): void {
    if (!is_array($text) || empty($text['context'])) {
      throw new \RuntimeException('The text has no context.');
    }
    $plural = isset($text['singular'], $text['plural']);
    $shipped = $plural ? $this->pluralValues($text['singular'], $text['plural']) : ($text['default'] ?? []);
    if (!is_array($shipped) || !$shipped) {
      throw new \RuntimeException('The text has no translations.');
    }
    // Translations for languages the site lacks or has locked are left out.
    $values = array_intersect_key($shipped, array_flip($langcodes));
    if (!$values) {
      $stats['kept']++;
      return;
    }

    $storage = $this->entityTypeManager->getStorage('texts');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('key', $key)
      ->condition('context', $text['context'])
      ->execute();

    if (!$ids) {
      $default_langcode = $this->languageManager->getDefaultLanguage()->getId();
      /** @var \Drupal\texts\TextsInterface $entity */
      $entity = $storage->create([
        'key' => $key,
        'context' => $text['context'],
        'plural' => $plural,
        'langcode' => $default_langcode,
        'translation' => $values[$default_langcode] ?? $values['en'] ?? reset($values),
      ]);
      foreach ($values as $langcode => $value) {
        if ($langcode !== $default_langcode) {
          $entity->addTranslation($langcode, ['translation' => $value]);
        }
      }
      $entity->save();
      $stats['created']++;
      return;
    }

    /** @var \Drupal\texts\TextsInterface $entity */
    $entity = $storage->load(reset($ids));
    $changed = FALSE;
    foreach ($values as $langcode => $value) {
      if (!$entity->hasTranslation($langcode)) {
        $entity->addTranslation($langcode, ['translation' => $value]);
        $stats['translated']++;
        $changed = TRUE;
      }
      elseif ($this->isUntouchedFallback($entity->getTranslation($langcode), $shipped)) {
        $entity->getTranslation($langcode)->setTranslationText($value);
        $stats['corrected']++;
        $changed = TRUE;
      }
    }
    if ($changed) {
      $entity->save();
    }
    else {
      $stats['kept']++;
    }
  }

  /**
   * Whether a translation holds the English default nobody chose.
   *
   * The frontend creates a missing text in the site's default language with
   * the English default. A translation that still has it in another language,
   * and was not saved again since it was created, was never edited.
   *
   * @param \Drupal\texts\TextsInterface $translation
   *   The translation.
   * @param array<string, string> $shipped
   *   The shipped translations, keyed by language, English included.
   */
  private function isUntouchedFallback(TextsInterface $translation, array $shipped): bool {
    $langcode = $translation->language()->getId();
    $english = $shipped['en'] ?? NULL;
    return $langcode !== 'en'
      && $english !== NULL
      && ($shipped[$langcode] ?? $english) !== $english
      && $translation->getTranslationText() === $english
      && $translation->get('changed')->value !== NULL
      && (int) $translation->get('changed')->value === (int) $translation->get('created')->value;
  }

  /**
   * Combines the singular and plural forms of a text per language.
   *
   * @param array<string, string> $singular
   *   The singular forms by language.
   * @param array<string, string> $plural
   *   The plural forms by language.
   *
   * @return array<string, string>
   *   The stored translations by language.
   */
  private function pluralValues(array $singular, array $plural): array {
    $values = [];
    foreach (array_keys($singular + $plural) as $langcode) {
      $values[$langcode] = ($singular[$langcode] ?? '') . PoItem::DELIMITER . ($plural[$langcode] ?? '');
    }
    return $values;
  }

}
