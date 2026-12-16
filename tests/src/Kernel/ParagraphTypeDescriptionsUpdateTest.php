<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\paragraphs\Entity\ParagraphsType;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Yaml\Yaml;

/**
 * Update 108005 updates the paragraph type descriptions (ICMS-821).
 */
#[Group('icms_core_logic')]
class ParagraphTypeDescriptionsUpdateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'language',
    'config_translation',
    'locale',
    'entity_reference_revisions',
    'paragraphs',
  ];

  /**
   * The descriptions the update ships, keyed by paragraph type.
   */
  protected array $descriptions;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system', 'language']);
    ConfigurableLanguage::createFromLangcode('de')->save();
    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';
    $this->descriptions = Yaml::parseFile(dirname(__DIR__, 3) . '/updates/108005-paragraph-type-descriptions.yml');
  }

  /**
   * Every entry has an English and a German text.
   */
  public function testPayloadIsComplete(): void {
    $this->assertNotEmpty($this->descriptions);
    foreach ($this->descriptions as $bundle => $texts) {
      $this->assertNotEmpty($texts['new']['en'] ?? '', "$bundle has an English description.");
      $this->assertNotEmpty($texts['new']['de'] ?? '', "$bundle has a German description.");
    }
  }

  /**
   * Shipped and empty descriptions are replaced, changed ones are kept.
   */
  public function testReplacesOnlyShippedOrEmptyDescriptions(): void {
    [$shipped, $empty, $custom] = array_slice(array_keys($this->descriptions), 0, 3);
    $this->createType($shipped, $this->descriptions[$shipped]['old']['en'] ?? '');
    $this->translate($shipped, $this->descriptions[$shipped]['old']['de'] ?? '');
    $this->createType($empty, '');
    $this->createType($custom, 'Our own text.');
    $this->translate($custom, 'Unser eigener Text.');

    icms_core_logic_update_108005();

    $this->assertSame($this->descriptions[$shipped]['new']['en'], $this->baseDescription($shipped));
    $this->assertSame($this->descriptions[$shipped]['new']['de'], $this->translatedDescription($shipped));
    $this->assertSame($this->descriptions[$empty]['new']['en'], $this->baseDescription($empty));
    $this->assertSame($this->descriptions[$empty]['new']['de'], $this->translatedDescription($empty), 'A missing translation is added.');
    $this->assertSame('Our own text.', $this->baseDescription($custom));
    $this->assertSame('Unser eigener Text.', $this->translatedDescription($custom));
  }

  /**
   * Types that are not installed (a bundle's) are skipped.
   */
  public function testSkipsMissingTypes(): void {
    $this->assertSame('No paragraph type description needed an update.', (string) icms_core_logic_update_108005());
    $this->assertSame([], ParagraphsType::loadMultiple());
  }

  /**
   * Creates a paragraph type with a description.
   */
  protected function createType(string $bundle, string $description): void {
    ParagraphsType::create([
      'id' => $bundle,
      'label' => $bundle,
      'description' => $description,
    ])->save();
  }

  /**
   * Sets the German description of a paragraph type.
   */
  protected function translate(string $bundle, string $description): void {
    if ($description === '') {
      return;
    }
    $this->container->get('language_manager')
      ->getLanguageConfigOverride('de', 'paragraphs.paragraphs_type.' . $bundle)
      ->set('description', $description)
      ->save();
  }

  /**
   * Returns the description in the base config.
   */
  protected function baseDescription(string $bundle): string {
    return (string) $this->config('paragraphs.paragraphs_type.' . $bundle)->get('description');
  }

  /**
   * Returns the German description.
   */
  protected function translatedDescription(string $bundle): string {
    return (string) $this->container->get('language_manager')
      ->getLanguageConfigOverride('de', 'paragraphs.paragraphs_type.' . $bundle)
      ->get('description');
  }

}
