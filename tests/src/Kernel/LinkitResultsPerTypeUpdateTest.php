<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\linkit\Entity\Profile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Update 108020 groups the link autocomplete by content type (ICMS-867).
 *
 * Only a node matcher that is still as shipped since update 9067 changes.
 */
#[Group('icms_core_logic')]
class LinkitResultsPerTypeUpdateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'node', 'linkit'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';
  }

  /**
   * The shipped node matcher groups by content type afterwards.
   */
  public function testShippedProfileGroupsByType(): void {
    $this->createProfile([]);
    icms_core_logic_update_108020();
    $this->assertTrue($this->getNodeSettings()['group_by_bundle']);
    // The other settings stay.
    $this->assertSame([], $this->getNodeSettings()['bundles']);
    $this->assertSame(100, $this->getNodeSettings()['limit']);
    $this->assertTrue($this->getNodeSettings()['include_unpublished']);
  }

  /**
   * A node matcher the project changed is left alone.
   *
   * @param array<string, mixed> $settings
   *   The changed settings.
   */
  #[DataProvider('customizedSettings')]
  public function testCustomizedProfileIsLeftAlone(array $settings): void {
    $this->createProfile($settings);
    $expected = $this->getNodeSettings();
    icms_core_logic_update_108020();
    $this->assertSame($expected, $this->getNodeSettings());
  }

  /**
   * Node matcher settings a project may have changed.
   *
   * @return array<string, array{array<string, mixed>}>
   *   The changed settings.
   */
  public static function customizedSettings(): array {
    return [
      'bundle list' => [['bundles' => ['icms_page' => 'icms_page', 'icms_news' => 'icms_news']]],
      'limit' => [['limit' => 50]],
      'unlimited' => [['limit' => 0]],
    ];
  }

  /**
   * Without a node matcher, nothing changes.
   */
  public function testProfileWithoutNodeMatcher(): void {
    Profile::create(['id' => 'content', 'label' => 'Content'])->save();
    icms_core_logic_update_108020();
    $this->assertNull(Profile::load('content')->getMatcherByEntityType('node'));
  }

  /**
   * Creates the "content" profile with the node matcher as of update 9067.
   *
   * @param array<string, mixed> $settings
   *   Settings that differ from the shipped ones.
   */
  protected function createProfile(array $settings): void {
    $profile = Profile::create(['id' => 'content', 'label' => 'Content']);
    $profile->addMatcher([
      'id' => 'entity:node',
      'settings' => $settings + [
        'metadata' => '[node:content-type:name] #[node:nid] | [node:created:olivero_medium] von [node:author]',
        'bundles' => [],
        'group_by_bundle' => FALSE,
        'substitution_type' => 'canonical',
        'limit' => 100,
        'include_unpublished' => TRUE,
      ],
      'weight' => 0,
    ]);
    $profile->save();
  }

  /**
   * Returns the saved settings of the node matcher.
   *
   * @return array<string, mixed>
   *   The settings.
   */
  protected function getNodeSettings(): array {
    $profile = \Drupal::entityTypeManager()->getStorage('linkit_profile')->loadUnchanged('content');
    return $profile->getMatcherByEntityType('node')->getConfiguration()['settings'];
  }

}
