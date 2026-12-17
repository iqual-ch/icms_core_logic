<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\Core\Serialization\Yaml;
use Drupal\KernelTests\KernelTestBase;
use Drupal\views\Entity\View;
use PHPUnit\Framework\Attributes\Group;

/**
 * Update 108018 links the media listings to the edit form (ICMS-843).
 */
#[Group('icms_core_logic')]
class MediaEditLinksUpdateTest extends KernelTestBase {

  private const array VIEWS = ['media', 'scheduler_scheduled_media'];

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'views'];

  /**
   * {@inheritdoc}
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
   * A site with the old views ends up with the exported ones.
   */
  public function testShippedViewsMatchTheExport(): void {
    foreach (self::VIEWS as $id) {
      $this->createOldView($id);
    }

    $message = icms_core_logic_update_108018();

    foreach (self::VIEWS as $id) {
      $this->assertStringContainsString($id, $message);
      $this->assertSame($this->readExport($id)['display']['default']['display_options']['fields'], $this->getFields($id), $id);
    }
    $this->assertStringStartsWith('No media listing', icms_core_logic_update_108018(), 'A second run changes nothing.');
  }

  /**
   * Other columns the project changed are kept.
   */
  public function testOtherColumnsAreKept(): void {
    $this->createOldView('media', static function (array &$fields): void {
      unset($fields['uid']);
      $fields['bundle']['label'] = 'Type of media';
    });

    icms_core_logic_update_108018();

    $fields = $this->getFields('media');
    $this->assertFalse($fields['name']['settings']['link_to_entity']);
    $this->assertArrayNotHasKey('uid', $fields);
    $this->assertSame('Type of media', $fields['bundle']['label']);
  }

  /**
   * A name column the project changed is left alone.
   */
  public function testCustomizedNameColumnIsLeftAlone(): void {
    $changes = [
      static function (array &$fields): void {
        $fields['name']['alter']['text'] = '<strong>{{ name }}</strong>';
      },
      static function (array &$fields): void {
        $fields['name']['settings']['link_to_entity'] = FALSE;
      },
      static function (array &$fields): void {
        $fields['name']['alter']['make_link'] = TRUE;
        $fields['name']['alter']['path'] = '/custom/{{ mid }}';
      },
      static function (array &$fields): void {
        unset($fields['name']);
      },
    ];
    foreach ($changes as $change) {
      $this->createOldView('media', $change);
      $before = $this->getFields('media');

      $this->assertStringStartsWith('No media listing', icms_core_logic_update_108018());
      $this->assertSame($before, $this->getFields('media'));
      View::load('media')->delete();
    }
  }

  /**
   * Without the views the update does nothing.
   */
  public function testWithoutViews(): void {
    $this->assertStringStartsWith('No media listing', icms_core_logic_update_108018());
  }

  /**
   * Creates a view as it was before the update.
   */
  private function createOldView(string $id, ?callable $change = NULL): void {
    $values = $this->readExport($id);
    unset($values['dependencies']);
    $fields = &$values['display']['default']['display_options']['fields'];
    unset($fields['edit_media']);
    $fields['name']['settings']['link_to_entity'] = TRUE;
    $fields['name']['alter']['alter_text'] = $id === 'media';
    $fields['name']['alter']['text'] = $id === 'media' ? '{{ status }} {{ name }}' : '';
    if ($change) {
      $change($fields);
    }
    // Stored directly: saving the entity needs the modules of every plugin.
    $this->config("views.view.$id")->setData($values)->save(TRUE);
  }

  /**
   * The exported config of a view.
   */
  private function readExport(string $id): array {
    return Yaml::decode((string) file_get_contents(DRUPAL_ROOT . "/../config/default/views.view.$id.yml"));
  }

  /**
   * The stored fields of a view's default display.
   */
  private function getFields(string $id): array {
    return $this->config("views.view.$id")->get('display.default.display_options.fields');
  }

}
