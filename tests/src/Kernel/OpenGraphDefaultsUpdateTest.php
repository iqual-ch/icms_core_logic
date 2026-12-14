<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\metatag\Entity\MetatagDefaults;
use PHPUnit\Framework\Attributes\Group;

/**
 * Update 108013 adds the Open Graph metatag defaults (ICMS-748).
 */
#[Group('icms_core_logic')]
class OpenGraphDefaultsUpdateTest extends KernelTestBase {

  /**
   * The og:image value the update sets.
   */
  const IMAGE = '[node:field_icms_image:entity:field_media_image:icms_og_image|"/og-image.png"]';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'token',
    'metatag',
    'metatag_open_graph',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';
    // Start from defaults without any Open Graph tag.
    foreach (['global', 'node', 'front'] as $id) {
      $this->setDefaults($id, ['title' => '[current-page:title]']);
    }
  }

  /**
   * Creates or replaces a metatag defaults entity with the given tags.
   */
  protected function setDefaults(string $id, array $tags): void {
    $storage = $this->container->get('entity_type.manager')->getStorage('metatag_defaults');
    if ($existing = $storage->load($id)) {
      $existing->delete();
    }
    MetatagDefaults::create(['id' => $id, 'label' => $id, 'tags' => $tags])->save();
  }

  /**
   * Returns the tags of a metatag defaults entity.
   */
  protected function tags(string $id): array {
    $this->container->get('entity_type.manager')->getStorage('metatag_defaults')->resetCache([$id]);
    return $this->container->get('entity_type.manager')->getStorage('metatag_defaults')->load($id)->get('tags');
  }

  /**
   * Missing tags are added, og:image once in global with its size.
   */
  public function testAddsMissingTags(): void {
    icms_core_logic_update_108013();

    $global = $this->tags('global');
    $this->assertSame(self::IMAGE, $global['og_image']);
    $this->assertSame('1200', $global['og_image_width']);
    $this->assertSame('630', $global['og_image_height']);
    $this->assertSame('website', $global['og_type']);
    $this->assertSame('[current-page:title]', $global['title'], 'Other tags stay.');

    $node = $this->tags('node');
    $this->assertSame('[node:title]', $node['og_title']);
    $this->assertSame('[node:body]', $node['og_description']);
    $this->assertArrayNotHasKey('og_image', $node, 'The image is inherited from global.');

    $front = $this->tags('front');
    $this->assertSame('[site:name]', $front['og_title']);
    $this->assertArrayNotHasKey('og_image', $front);
  }

  /**
   * Values a project set, even empty ones, are kept.
   */
  public function testKeepsExistingValues(): void {
    $this->setDefaults('node', ['og_title' => 'Our title', 'og_type' => '']);

    icms_core_logic_update_108013();

    $node = $this->tags('node');
    $this->assertSame('Our title', $node['og_title']);
    $this->assertSame('', $node['og_type']);
    $this->assertSame('[node:body]', $node['og_description'], 'Missing tags are still added.');
  }

  /**
   * A tag set in global is not copied into node and front.
   */
  public function testDoesNotOverrideInheritedTags(): void {
    $this->setDefaults('global', ['og_title' => 'Global title']);

    icms_core_logic_update_108013();

    $this->assertSame('Global title', $this->tags('global')['og_title']);
    $this->assertArrayNotHasKey('og_title', $this->tags('node'));
    $this->assertArrayNotHasKey('og_title', $this->tags('front'));
    $this->assertSame('[node:body]', $this->tags('node')['og_description']);
  }

  /**
   * The image size is not added next to another og:image.
   */
  public function testSkipsImageSizeForCustomImage(): void {
    $this->setDefaults('global', ['og_image' => '[site:url]/logo.png']);

    icms_core_logic_update_108013();

    $global = $this->tags('global');
    $this->assertSame('[site:url]/logo.png', $global['og_image']);
    $this->assertArrayNotHasKey('og_image_width', $global);
    $this->assertArrayNotHasKey('og_image_height', $global);
    $this->assertSame('website', $global['og_type']);
  }

  /**
   * The image size is skipped as well when a specific default has its own image.
   */
  public function testSkipsImageSizeForCustomImageInNode(): void {
    $this->setDefaults('node', ['og_image' => '[node:url]/own.png']);

    icms_core_logic_update_108013();

    $global = $this->tags('global');
    $this->assertSame(self::IMAGE, $global['og_image']);
    $this->assertArrayNotHasKey('og_image_width', $global);
    $this->assertSame('[node:url]/own.png', $this->tags('node')['og_image']);
  }

  /**
   * A second run changes nothing.
   */
  public function testSecondRunChangesNothing(): void {
    icms_core_logic_update_108013();
    $before = [$this->tags('global'), $this->tags('node'), $this->tags('front')];

    $message = (string) icms_core_logic_update_108013();

    $this->assertSame('The metatag defaults already set every Open Graph tag.', $message);
    $this->assertSame($before, [$this->tags('global'), $this->tags('node'), $this->tags('front')]);
  }

}
