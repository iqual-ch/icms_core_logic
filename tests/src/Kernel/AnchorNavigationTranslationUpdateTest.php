<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Field\Entity\BaseFieldOverride;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\language\Entity\ContentLanguageSettings;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use PHPUnit\Framework\Attributes\Group;

/**
 * Update 108007 aligns the anchor navigation translation settings (ICMS-1056).
 */
#[Group('icms_core_logic')]
class AnchorNavigationTranslationUpdateTest extends KernelTestBase {

  /**
   * The paragraph type of the anchor navigation.
   */
  protected const BUNDLE = 'icms_layout_anchor_navigation';

  /**
   * The config the update changes.
   */
  protected const CONFIG_NAME = 'language.content_settings.paragraph.' . self::BUNDLE;

  /**
   * The messages of the update.
   */
  protected const CHANGED = 'The anchor navigation now limits untranslatable fields to the default translation.';
  protected const UNCHANGED = 'The anchor navigation already limits untranslatable fields to the default translation.';
  protected const MISSING = 'The anchor navigation has no content translation settings to change.';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'language',
    'content_translation',
    'entity_reference_revisions',
    'paragraphs',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('paragraph');
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('de')->save();
    ParagraphsType::create(['id' => self::BUNDLE, 'label' => 'Anchor navigation'])->save();
    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';
  }

  /**
   * Creates the settings that update 9051 ships.
   *
   * @param string|null $hide
   *   The untranslatable_fields_hide value, or NULL to keep the shipped one.
   * @param bool $enabled
   *   Whether the paragraph type is translatable.
   */
  protected function createSettings(?string $hide = NULL, bool $enabled = FALSE): void {
    $record = Yaml::decode((string) file_get_contents(dirname(__DIR__, 3) . '/config/update/9051/' . self::CONFIG_NAME . '.yml'));
    $record['third_party_settings']['content_translation']['enabled'] = $enabled;
    if ($hide !== NULL) {
      $record['third_party_settings']['content_translation']['bundle_settings']['untranslatable_fields_hide'] = $hide;
    }
    ContentLanguageSettings::create($record)->save();
  }

  /**
   * The setting is switched once, everything else is kept.
   */
  public function testSettingIsSwitchedOnce(): void {
    $this->createSettings('0');
    $expected = $this->config(self::CONFIG_NAME)->getRawData();
    $expected['third_party_settings']['content_translation']['bundle_settings']['untranslatable_fields_hide'] = '1';

    $this->assertSame(self::CHANGED, icms_core_logic_update_108007());
    $this->assertSame($expected, $this->config(self::CONFIG_NAME)->getRawData());

    $this->assertSame(self::UNCHANGED, icms_core_logic_update_108007());
    $this->assertSame($expected, $this->config(self::CONFIG_NAME)->getRawData());
  }

  /**
   * The settings update 9051 ships now need no change.
   */
  public function testShippedSettingsNeedNoChange(): void {
    $this->createSettings();
    $this->assertSame(self::UNCHANGED, icms_core_logic_update_108007());
  }

  /**
   * Missing settings are not created.
   */
  public function testMissingSettingsAreNotCreated(): void {
    $this->assertSame(self::MISSING, icms_core_logic_update_108007());
    $this->assertTrue($this->config(self::CONFIG_NAME)->isNew());

    // Settings without the content_translation part stay without it.
    ContentLanguageSettings::create([
      'target_entity_type_id' => 'paragraph',
      'target_bundle' => self::BUNDLE,
    ])->save();
    $this->assertSame(self::MISSING, icms_core_logic_update_108007());
    $this->assertNull($this->config(self::CONFIG_NAME)->get('third_party_settings.content_translation'));
  }

  /**
   * A draft that changes an untranslatable field is valid after the update.
   */
  public function testDraftWithUntranslatableChangeIsValid(): void {
    $this->createSettings('0', TRUE);
    $definition = $this->container->get('entity_field.manager')->getBaseFieldDefinitions('paragraph')['status'];
    BaseFieldOverride::createFromBaseFieldDefinition($definition, self::BUNDLE)
      ->setTranslatable(FALSE)
      ->save();

    $paragraph = Paragraph::create(['type' => self::BUNDLE, 'langcode' => 'en', 'status' => TRUE]);
    $paragraph->save();
    $paragraph->addTranslation('de')->save();

    $message = 'Non-translatable fields can only be changed when updating the current revision.';
    $this->assertContains($message, $this->validateDraft((int) $paragraph->id()));

    $this->assertSame(self::CHANGED, icms_core_logic_update_108007());
    $this->assertSame([], $this->validateDraft((int) $paragraph->id()));
  }

  /**
   * Validates a draft of a paragraph that changes its untranslatable status.
   *
   * @param int $id
   *   The paragraph ID.
   *
   * @return string[]
   *   The violation messages.
   */
  protected function validateDraft(int $id): array {
    $storage = $this->container->get('entity_type.manager')->getStorage('paragraph');
    $storage->resetCache();
    // Work on a clone, like an entity form: the storage returns the same object
    // for the stored revision that the validation compares the draft with.
    $draft = clone $storage->load($id);
    $draft->setNewRevision();
    $draft->isDefaultRevision(FALSE);
    $draft->set('status', FALSE);
    $messages = [];
    foreach ($draft->validate() as $violation) {
      $messages[] = (string) $violation->getMessage();
    }
    return $messages;
  }

}
