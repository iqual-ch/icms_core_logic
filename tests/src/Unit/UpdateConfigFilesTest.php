<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\Component\Uuid\Uuid;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The YAML files the update hooks import are well-formed and self-consistent.
 *
 * Update hooks create config entities from config/update/{hook}/*.yml. A typo
 * in a file name, a missing dependency or a broken language override only
 * shows on a client site, so every file is checked here without a database.
 */
#[Group('icms_core_logic')]
class UpdateConfigFilesTest extends UnitTestCase {

  /**
   * The config/update directory of the package.
   */
  protected function updateDirectory(): string {
    return dirname(__DIR__, 3) . '/config/update';
  }

  /**
   * Config entity types by the prefix of their config names.
   */
  protected const ID_PATTERNS = [
    'paragraphs.paragraphs_type.' => 'paragraphs_type',
    'field.storage.' => 'field_storage_config',
    'field.field.' => 'field_config',
    'core.entity_form_display.' => 'entity_form_display',
    'core.entity_view_display.' => 'entity_view_display',
    'language.content_settings.' => 'language_content_settings',
  ];

  /**
   * The update directories that ship config.
   */
  public static function updateDirectories(): array {
    $directories = [];
    foreach (glob(dirname(__DIR__, 3) . '/config/update/*', GLOB_ONLYDIR) as $path) {
      $directories[basename($path)] = [basename($path)];
    }
    return $directories;
  }

  /**
   * The update directories include the two with the paragraph payloads.
   */
  public function testPayloadDirectoriesExist(): void {
    $directories = array_map('strval', array_keys(self::updateDirectories()));
    $this->assertContains('9014', $directories);
    $this->assertContains('9050', $directories);
  }

  /**
   * Each file is a YAML map named after the config it holds.
   */
  #[DataProvider('updateDirectories')]
  public function testFilesAreWellFormed(string $directory): void {
    $files = glob($this->updateDirectory() . "/$directory/*.yml");
    $this->assertNotEmpty($files, "$directory ships config.");
    $uuids = [];
    foreach ($files as $file) {
      $name = basename($file, '.yml');
      $record = Yaml::decode((string) file_get_contents($file));
      $this->assertIsArray($record, "$name is a YAML map.");
      $this->assertNotEmpty($record, "$name is not empty.");
      $this->assertMatchesRegularExpression('/^[a-z]{2}$/', $record['langcode'] ?? '', "$name has a langcode.");
      $this->assertArrayHasKey('status', $record, "$name has a status.");
      if (isset($record['uuid'])) {
        $this->assertTrue(Uuid::isValid($record['uuid']), "$name has a valid UUID.");
        $this->assertArrayNotHasKey($record['uuid'], $uuids, "$name does not reuse the UUID of " . ($uuids[$record['uuid']] ?? ''));
        $uuids[$record['uuid']] = $name;
      }
      foreach (self::ID_PATTERNS as $prefix => $unused) {
        if (str_starts_with($name, $prefix)) {
          $this->assertSame(substr($name, strlen($prefix)), $this->expectedId($name, $record), "The id of $name matches its file name.");
        }
      }
    }
  }

  /**
   * The id a config record must have for its config name.
   */
  protected function expectedId(string $name, array $record): string {
    if (str_starts_with($name, 'paragraphs.paragraphs_type.')) {
      return $record['id'];
    }
    if (str_starts_with($name, 'field.storage.')) {
      return $record['id'];
    }
    if (str_starts_with($name, 'field.field.')) {
      return $record['entity_type'] . '.' . $record['bundle'] . '.' . $record['field_name'];
    }
    if (str_starts_with($name, 'core.entity_')) {
      return $record['targetEntityType'] . '.' . $record['bundle'] . '.' . $record['mode'];
    }
    return $record['id'];
  }

  /**
   * Config a file depends on exists in the update payloads or the project.
   */
  #[DataProvider('updateDirectories')]
  public function testConfigDependenciesAreMet(string $directory): void {
    $known = $this->knownConfigNames();
    foreach (glob($this->updateDirectory() . "/$directory/*.yml") as $file) {
      $name = basename($file, '.yml');
      $record = Yaml::decode((string) file_get_contents($file));
      foreach ($record['dependencies']['config'] ?? [] as $dependency) {
        $this->assertContains($dependency, $known, "$name depends on $dependency, which no update ships and the project does not export.");
      }
    }
  }

  /**
   * Each config translation belongs to config the same update or project has.
   */
  #[DataProvider('updateDirectories')]
  public function testConfigTranslationsMatchConfig(string $directory): void {
    $known = $this->knownConfigNames();
    $languages = glob($this->updateDirectory() . "/$directory/language/*", GLOB_ONLYDIR) ?: [];
    $this->addToAssertionCount(1);
    foreach ($languages as $language_directory) {
      $langcode = basename($language_directory);
      $this->assertMatchesRegularExpression('/^[a-z]{2}$/', $langcode);
      foreach (glob("$language_directory/*.yml") as $file) {
        $name = basename($file, '.yml');
        $data = Yaml::decode((string) file_get_contents($file));
        $this->assertIsArray($data, "$langcode/$name is a YAML map.");
        $this->assertNotEmpty($data, "$langcode/$name is not empty.");
        $this->assertContains($name, $known, "$langcode/$name translates config that does not exist.");
      }
    }
  }

  /**
   * Every language has the same translated config.
   */
  #[DataProvider('updateDirectories')]
  public function testEveryLanguageTranslatesTheSameConfig(string $directory): void {
    $names = [];
    foreach (glob($this->updateDirectory() . "/$directory/language/*", GLOB_ONLYDIR) ?: [] as $language_directory) {
      $files = array_map(static fn (string $file) => basename($file), glob("$language_directory/*.yml"));
      sort($files);
      $names[basename($language_directory)] = $files;
    }
    if (!$names) {
      $this->addToAssertionCount(1);
      return;
    }
    $this->assertCount(1, array_unique(array_map('serialize', $names)), 'de, fr and it translate the same config.');
  }

  /**
   * The names of all config the payloads and the project export have.
   *
   * @return string[]
   *   The config names.
   */
  protected function knownConfigNames(): array {
    static $known;
    if ($known === NULL) {
      $known = [];
      $patterns = [
        $this->updateDirectory() . '/*/*.yml',
        dirname(__DIR__, 5) . '/config/default/*.yml',
      ];
      foreach ($patterns as $pattern) {
        foreach (glob($pattern) as $file) {
          $known[] = basename($file, '.yml');
        }
      }
    }
    return $known;
  }

}
