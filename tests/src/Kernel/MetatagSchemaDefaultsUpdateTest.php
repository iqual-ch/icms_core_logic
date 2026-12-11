<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\icms_core_logic\MetatagSchemaDefaults;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The update hook that fixes the JSON-LD author and language defaults.
 *
 * Existing projects carry the old shipped values (a /user/N author, a language
 * name in inLanguage). The hook must replace exactly those and leave anything
 * a project customised alone.
 */
#[Group('icms_core_logic')]
class MetatagSchemaDefaultsUpdateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system'];

  /**
   * {@inheritdoc}
   *
   * The metatag schema is not needed to test plain string replacement.
   */
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';
  }

  /**
   * Saves a metatag defaults config object with the given tags.
   */
  protected function createDefaults(string $id, array $tags): void {
    $this->config('metatag.metatag_defaults.' . $id)
      ->setData(['id' => $id, 'label' => $id, 'tags' => $tags])
      ->save();
  }

  /**
   * The old shipped values are replaced, in every defaults object.
   */
  public function testOldDefaultsAreReplaced(): void {
    $this->createDefaults('front', [
      'schema_web_page_author' => MetatagSchemaDefaults::OLD_AUTHOR,
      'schema_web_page_in_language' => MetatagSchemaDefaults::OLD_LANGUAGE,
      'title' => '[node:title]',
    ]);
    $this->createDefaults('node__icms_news', [
      'schema_article_author' => MetatagSchemaDefaults::OLD_AUTHOR,
    ]);

    $message = icms_core_logic_update_108014();

    $front = $this->config('metatag.metatag_defaults.front')->get('tags');
    $this->assertSame(MetatagSchemaDefaults::NEW_AUTHOR, $front['schema_web_page_author']);
    $this->assertSame('[language:langcode]', $front['schema_web_page_in_language']);
    $this->assertSame('[node:title]', $front['title']);
    $this->assertSame(
      MetatagSchemaDefaults::NEW_AUTHOR,
      $this->config('metatag.metatag_defaults.node__icms_news')->get('tags.schema_article_author'),
    );
    $this->assertStringContainsString('metatag.metatag_defaults.front', $message);
    $this->assertStringContainsString('metatag.metatag_defaults.node__icms_news', $message);
  }

  /**
   * A value a project customised stays untouched, and so does its object.
   */
  public function testCustomisedValuesAreKept(): void {
    $custom_author = 'a:2:{s:5:"@type";s:6:"Person";s:4:"name";s:8:"Jane Doe";}';
    $this->createDefaults('node__icms_page', [
      'schema_web_page_author' => $custom_author,
      'schema_web_page_in_language' => '[language:name] (custom)',
    ]);

    $message = icms_core_logic_update_108014();

    $tags = $this->config('metatag.metatag_defaults.node__icms_page')->get('tags');
    $this->assertSame($custom_author, $tags['schema_web_page_author']);
    $this->assertSame('[language:name] (custom)', $tags['schema_web_page_in_language']);
    $this->assertStringNotContainsString('node__icms_page', $message);
  }

  /**
   * A second run changes nothing.
   */
  public function testSecondRunChangesNothing(): void {
    $this->createDefaults('front', [
      'schema_web_page_author' => MetatagSchemaDefaults::OLD_AUTHOR,
    ]);

    icms_core_logic_update_108014();
    $after_first = $this->config('metatag.metatag_defaults.front')->getRawData();
    $this->assertSame([], MetatagSchemaDefaults::migrate($this->container->get('config.factory')));
    $this->assertSame($after_first, $this->config('metatag.metatag_defaults.front')->getRawData());
  }

}
