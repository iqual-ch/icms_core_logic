<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;

/**
 * The listing paragraph offers every installed content type as an option.
 *
 * The rule is "all node types": a type is not filtered by an icms_ prefix, so
 * a project's own content types can be listed too. Bundles installed later
 * show up without a config change.
 */
#[Group('icms_core_logic')]
class ContentTypesAllowedValuesTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'field', 'options', 'node', 'text', 'filter'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['node']);
    require_once dirname(__DIR__, 3) . '/icms_core_logic.module';
  }

  /**
   * Creates a field storage the callback is the allowed values source of.
   */
  protected function createStorage(): FieldStorageConfig {
    $storage = FieldStorageConfig::create([
      'field_name' => 'field_icms_content_types',
      'entity_type' => 'node',
      'type' => 'list_string',
      'cardinality' => -1,
      'settings' => ['allowed_values' => [], 'allowed_values_function' => 'icms_core_logic_content_types_allowed_values'],
    ]);
    $storage->save();
    return $storage;
  }

  /**
   * With no node types, there are no options.
   */
  public function testNoContentTypesNoOptions(): void {
    $this->assertSame([], icms_core_logic_content_types_allowed_values($this->createStorage()));
  }

  /**
   * Types are keyed by machine name, labelled, and sorted by label.
   */
  public function testOptionsAreKeyedByMachineNameAndSortedByLabel(): void {
    NodeType::create(['type' => 'icms_news', 'name' => 'News'])->save();
    NodeType::create(['type' => 'icms_event', 'name' => 'event'])->save();
    NodeType::create(['type' => 'icms_page', 'name' => 'Page'])->save();
    NodeType::create(['type' => 'project_case', 'name' => 'Zebra case'])->save();
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();

    $options = icms_core_logic_content_types_allowed_values($this->createStorage());

    $this->assertSame([
      'article' => 'Article',
      'icms_event' => 'event',
      'icms_news' => 'News',
      'icms_page' => 'Page',
      'project_case' => 'Zebra case',
    ], $options, 'Every node type is offered, case-insensitively sorted by label. Non-ICMS types are not excluded.');
  }

  /**
   * A type created later appears, and a deleted one disappears.
   */
  public function testOptionsFollowTheInstalledTypes(): void {
    $storage = $this->createStorage();
    NodeType::create(['type' => 'icms_page', 'name' => 'Page'])->save();
    $this->assertSame(['icms_page' => 'Page'], icms_core_logic_content_types_allowed_values($storage));

    NodeType::create(['type' => 'icms_news', 'name' => 'News'])->save();
    $this->assertSame(['icms_news' => 'News', 'icms_page' => 'Page'], icms_core_logic_content_types_allowed_values($storage));

    NodeType::load('icms_page')->delete();
    $this->assertSame(['icms_news' => 'News'], icms_core_logic_content_types_allowed_values($storage));
  }

  /**
   * The result stays cacheable, and the field uses it as allowed values.
   */
  public function testCacheableAndUsedByTheField(): void {
    NodeType::create(['type' => 'icms_page', 'name' => 'Page'])->save();
    $storage = $this->createStorage();
    $cacheable = TRUE;
    icms_core_logic_content_types_allowed_values($storage, NULL, $cacheable);
    $this->assertTrue($cacheable, 'The callback leaves the result cacheable.');

    $this->assertSame(['icms_page' => 'Page'], options_allowed_values($storage));
    // Core keeps the values for the rest of the request, a new request sees
    // the new type.
    NodeType::create(['type' => 'icms_news', 'name' => 'News'])->save();
    $this->assertSame(['icms_page' => 'Page'], options_allowed_values($storage));
    drupal_static_reset('options_allowed_values');
    $this->assertSame(['icms_news' => 'News', 'icms_page' => 'Page'], options_allowed_values($storage));
  }

}
