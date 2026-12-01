<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\MediaType;
use Drupal\paragraphs\Entity\ParagraphsType;
use PHPUnit\Framework\Attributes\Group;

/**
 * Update 108002 allows audio media in the Downloads layout (ICMS-928).
 */
#[Group('icms_core_logic')]
class DownloadsAudioUpdateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'media',
    'entity_reference_revisions',
    'paragraphs',
  ];

  /**
   * Audio is added to the target bundles once; a second run changes nothing.
   */
  public function testAudioAdded(): void {
    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';
    MediaType::create(['id' => 'audio', 'label' => 'Audio', 'source' => 'audio_file'])->save();
    MediaType::create(['id' => 'document', 'label' => 'Document', 'source' => 'file'])->save();
    ParagraphsType::create(['id' => 'icms_layout_downloads', 'label' => 'Downloads'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_icms_documents',
      'entity_type' => 'paragraph',
      'type' => 'entity_reference',
      'cardinality' => -1,
      'settings' => ['target_type' => 'media'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_icms_documents',
      'entity_type' => 'paragraph',
      'bundle' => 'icms_layout_downloads',
      'settings' => [
        'handler' => 'default:media',
        'handler_settings' => ['target_bundles' => ['document' => 'document']],
      ],
    ])->save();

    $this->assertSame('The Downloads layout now accepts audio media.', icms_core_logic_update_108002());
    $field = FieldConfig::loadByName('paragraph', 'icms_layout_downloads', 'field_icms_documents');
    $this->assertSame(['audio' => 'audio', 'document' => 'document'], $field->getSetting('handler_settings')['target_bundles']);
    $this->assertContains('media.type.audio', $field->getDependencies()['config']);

    $this->assertSame('The Downloads layout already accepts audio media.', icms_core_logic_update_108002());

    // A field without target bundles accepts every media type: it is kept.
    $field->setSetting('handler_settings', ['target_bundles' => NULL])->save();
    $this->assertSame('The Downloads layout accepts every media type, audio included.', icms_core_logic_update_108002());
    $field = FieldConfig::loadByName('paragraph', 'icms_layout_downloads', 'field_icms_documents');
    $this->assertEmpty($field->getSetting('handler_settings')['target_bundles']);
  }

}
