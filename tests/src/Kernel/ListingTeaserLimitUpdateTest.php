<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Update 108016 adds the "Number of teasers" option to listings (ICMS-846).
 *
 * Core and every bundle listing layout get the same field from the shared
 * helper. Sites that had the layout before the option existed must end up
 * like a fresh install, without losing what the project changed.
 */
#[Group('icms_core_logic')]
class ListingTeaserLimitUpdateTest extends KernelTestBase {

  /**
   * The help text editors see.
   */
  protected const HELP = '<strong>Empty:</strong> 12 in an overview, 3 otherwise. <strong>0:</strong> displays all teasers.';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'language',
    'field',
    'file',
    'entity_reference_revisions',
    'paragraphs',
  ];

  /**
   * {@inheritdoc}
   *
   * The GraphQL server config has no schema in this test.
   */
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('paragraph');
    $this->installConfig(['system', 'language']);
    ConfigurableLanguage::createFromLangcode('de')->save();
    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';

    foreach (['icms_layout_listing', 'icms_layout_news'] as $type) {
      ParagraphsType::create(['id' => $type, 'label' => $type])->save();
      EntityFormDisplay::create([
        'targetEntityType' => 'paragraph',
        'bundle' => $type,
        'mode' => 'default',
        'status' => TRUE,
      ])->save();
    }
    $this->config('graphql.graphql_servers.graphql')->set('name', 'graphql')->save();
  }

  /**
   * {@inheritdoc}
   *
   * Registers the config installer as icms_core_logic.services.yml defines
   * it, without enabling icms_core_logic and its dependencies.
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $services = Yaml::decode((string) file_get_contents(dirname(__DIR__, 3) . '/icms_core_logic.services.yml'));
    $definition = $services['services']['icms_core_logic.update_config_installer'];
    $container->register('icms_core_logic.update_config_installer', $definition['class'])
      ->setArguments(array_map(static fn (string $id) => new Reference(substr($id, 1)), $definition['arguments']))
      ->setPublic(TRUE);
  }

  /**
   * The listing gets storage, field, form widget, translation and schema.
   */
  public function testCreatesTheOptionOnTheListing(): void {
    $message = icms_core_logic_update_108016();

    $storage = FieldStorageConfig::loadByName('paragraph', 'field_icms_teaser_limit');
    $this->assertSame('integer', $storage->getType());
    $this->assertTrue($storage->getSetting('unsigned'), 'Negative numbers are not storable.');

    $field = FieldConfig::loadByName('paragraph', 'icms_layout_listing', 'field_icms_teaser_limit');
    $this->assertSame('Number of teasers', $field->label());
    $this->assertSame(self::HELP, $field->getDescription());
    $this->assertFalse($field->isRequired(), 'An empty value keeps existing paragraphs saveable.');
    $this->assertSame(0, $field->getSetting('min'), 'Only whole numbers >= 0 are permitted.');
    $this->assertNull($field->getSetting('max'));
    $this->assertEmpty($field->getDefaultValueLiteral(), 'New listings start empty: the standard display.');

    $display = EntityFormDisplay::load('paragraph.icms_layout_listing.default');
    $this->assertSame('number', $display->getComponent('field_icms_teaser_limit')['type'] ?? NULL, 'Editors can set it.');
    $this->assertSame('Standard (12|3)', $display->getComponent('field_icms_teaser_limit')['settings']['placeholder'] ?? NULL, 'The empty field says what it means.');

    $this->assertSame('field_icms_teaser_limit', $this->config('graphql.graphql_servers.graphql')->get('schema_configuration.core_composable.fields.paragraph.field_icms_teaser_limit'), 'The frontend can query it.');

    $translation = \Drupal::languageManager()->getLanguageConfigOverride('de', 'field.field.paragraph.icms_layout_listing.field_icms_teaser_limit');
    $this->assertSame('Anzahl Teaser', $translation->get('label'), 'The label is translated.');
    $this->assertNotSame(self::HELP, $translation->get('description'), 'The help text is translated.');

    $this->assertStringContainsString('Added the number of teasers field to icms_layout_listing.', $message);
  }

  /**
   * Existing and new listings have no value: the standard (paged) display.
   */
  public function testExistingAndNewListingsStayEmpty(): void {
    $existing = Paragraph::create(['type' => 'icms_layout_listing']);
    $existing->save();
    $id = $existing->id();

    icms_core_logic_update_108016();

    $reloaded = Paragraph::load($id);
    $this->assertTrue($reloaded->get('field_icms_teaser_limit')->isEmpty(), 'A listing from before the update has no value, so the frontend keeps paging.');
    $this->assertNull($reloaded->get('field_icms_teaser_limit')->value);

    $new = Paragraph::create(['type' => 'icms_layout_listing']);
    $this->assertTrue($new->get('field_icms_teaser_limit')->isEmpty(), 'A new listing starts empty: the standard display with "Load more".');

    // Saving the existing listing again does not fill the field either.
    $reloaded->save();
    $this->assertTrue(Paragraph::load($id)->get('field_icms_teaser_limit')->isEmpty());
  }

  /**
   * The helper serves a bundle's listing layout with the paragraph type swapped.
   */
  public function testCreatesTheOptionOnBundleListing(): void {
    $messages = _icms_core_logic_add_teaser_limit('icms_layout_news');

    $field = FieldConfig::loadByName('paragraph', 'icms_layout_news', 'field_icms_teaser_limit');
    $this->assertSame('paragraph.icms_layout_news.field_icms_teaser_limit', $field->id());
    $this->assertSame('icms_layout_news', $field->getTargetBundle());
    $this->assertContains('paragraphs.paragraphs_type.icms_layout_news', $field->getDependencies()['config']);
    $this->assertNotContains('paragraphs.paragraphs_type.icms_layout_listing', $field->getDependencies()['config']);
    $this->assertNotEmpty(EntityFormDisplay::load('paragraph.icms_layout_news.default')->getComponent('field_icms_teaser_limit'));
    $this->assertNotEmpty($messages);

    $this->assertNull(FieldConfig::loadByName('paragraph', 'icms_layout_listing', 'field_icms_teaser_limit'), 'Other listings are untouched.');
  }

  /**
   * A paragraph type the site does not have is skipped.
   */
  public function testSkipsMissingParagraphType(): void {
    $this->assertSame(['Skipped: the paragraph type icms_layout_event does not exist.'], _icms_core_logic_add_teaser_limit('icms_layout_event'));
    $this->assertNull(FieldStorageConfig::loadByName('paragraph', 'field_icms_teaser_limit'));
  }

  /**
   * A second run changes nothing, and project changes survive.
   */
  public function testKeepsWhatTheProjectChanged(): void {
    icms_core_logic_update_108016();

    $field = FieldConfig::loadByName('paragraph', 'icms_layout_listing', 'field_icms_teaser_limit');
    $field->setDescription('Our own help text.')->save();
    $display = EntityFormDisplay::load('paragraph.icms_layout_listing.default');
    $display->setComponent('field_icms_teaser_limit', ['type' => 'number', 'weight' => 99, 'settings' => ['placeholder' => 'x']])->save();
    $uuid = FieldStorageConfig::loadByName('paragraph', 'field_icms_teaser_limit')->uuid();

    $this->assertSame('The listing layout already has the number of teasers field.', icms_core_logic_update_108016());

    $this->assertSame('Our own help text.', FieldConfig::loadByName('paragraph', 'icms_layout_listing', 'field_icms_teaser_limit')->getDescription());
    $this->assertSame(99, EntityFormDisplay::load('paragraph.icms_layout_listing.default')->getComponent('field_icms_teaser_limit')['weight']);
    $this->assertSame($uuid, FieldStorageConfig::loadByName('paragraph', 'field_icms_teaser_limit')->uuid());
  }

  /**
   * A shared storage that another listing created first is reused.
   */
  public function testReusesTheSharedStorage(): void {
    _icms_core_logic_add_teaser_limit('icms_layout_news');
    $uuid = FieldStorageConfig::loadByName('paragraph', 'field_icms_teaser_limit')->uuid();

    icms_core_logic_update_108016();

    $this->assertSame($uuid, FieldStorageConfig::loadByName('paragraph', 'field_icms_teaser_limit')->uuid());
    $this->assertNotNull(FieldConfig::loadByName('paragraph', 'icms_layout_listing', 'field_icms_teaser_limit'));
  }

}
