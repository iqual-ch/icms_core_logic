<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\Core\Datetime\Entity\DateFormat;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\content_moderation\Traits\ContentModerationTestTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;

/**
 * Upgrade path of scheduled publishing on moderated content (ICMS-786).
 *
 * A site scheduled content before scheduler_content_moderation_integration
 * was installed: the update installs it, the post update sets the states.
 *
 * @see icms_core_logic_update_108015()
 * @see icms_core_logic_post_update_scheduler_default_states()
 */
#[Group('icms_core_logic')]
class SchedulerModerationUpgradeTest extends KernelTestBase {

  use ContentModerationTestTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'content_moderation',
    'datetime',
    'entity_reference_revisions',
    'field',
    'file',
    'filter',
    'icms_core_logic',
    'node',
    'options',
    'paragraphs',
    'paragraphs_blokkli',
    'scheduler',
    'system',
    'text',
    'user',
    'views',
    'workflows',
  ];

  /**
   * The update installs the module, adds the selectors and sets the states.
   */
  public function testUpgrade(): void {
    $this->installSchema('node', 'node_access');
    $this->installEntitySchema('node');
    $this->installEntitySchema('user');
    $this->installEntitySchema('content_moderation_state');
    $this->installConfig(['content_moderation', 'filter', 'node']);
    DateFormat::create(['id' => 'long', 'label' => 'Long', 'pattern' => 'l, F j, Y - H:i'])->save();
    $node_type = NodeType::create(['type' => 'moderated', 'name' => 'Moderated']);
    $node_type->setThirdPartySetting('scheduler', 'publish_enable', TRUE);
    $node_type->setThirdPartySetting('scheduler', 'unpublish_enable', TRUE);
    $node_type->save();
    $workflow = $this->createEditorialWorkflow();
    $workflow->getTypePlugin()->addEntityTypeAndBundle('node', 'moderated');
    $workflow->save();
    EntityFormDisplay::create(['targetEntityType' => 'node', 'bundle' => 'moderated', 'mode' => 'default', 'status' => TRUE])
      ->setComponent('publish_on', ['type' => 'datetime_timestamp_no_default'])
      ->setComponent('unpublish_on', ['type' => 'datetime_timestamp_no_default'])
      ->save();
    $this->setUpCurrentUser([], [], TRUE);

    $time = strtotime('+1 day');
    $nodes = [
      'draft' => ['draft', ['publish_on' => $time, 'unpublish_on' => $time + 60], 'published', 'archived'],
      'published' => ['published', ['unpublish_on' => $time], NULL, 'archived'],
      'unreachable' => ['draft', ['unpublish_on' => $time], NULL, NULL],
    ];
    foreach ($nodes as $case => [$state, $dates]) {
      $node = Node::create(['type' => 'moderated', 'title' => $case, 'moderation_state' => $state] + $dates);
      $node->save();
      $nodes[$case][] = $node->id();
      $nodes[$case][] = $node->getRevisionId();
    }

    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';
    require_once dirname(__DIR__, 3) . '/icms_core_logic.post_update.php';
    $this->assertSame('Installed scheduler_content_moderation_integration.', icms_core_logic_update_108015());
    $this->assertTrue($this->container->get('module_handler')->moduleExists('scheduler_content_moderation_integration'));
    $sandbox = [];
    do {
      $message = icms_core_logic_post_update_scheduler_default_states($sandbox);
    } while ($sandbox['#finished'] < 1);
    $this->assertSame('Set the default scheduling state on 2 of 3 scheduled items.', $message);

    $display = EntityFormDisplay::load('node.moderated.default');
    $this->assertSame('scheduler_moderation', $display->getComponent('publish_state')['type'] ?? NULL);
    $this->assertSame('scheduler_moderation', $display->getComponent('unpublish_state')['type'] ?? NULL);

    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    foreach ($nodes as $case => [, , $publish_state, $unpublish_state, $nid, $revision_id]) {
      $storage->resetCache([$nid]);
      $node = $storage->load($nid);
      $this->assertSame($publish_state, $node->get('publish_state')->value, "$case: publish state");
      $this->assertSame($unpublish_state, $node->get('unpublish_state')->value, "$case: unpublish state");
      $this->assertSame($revision_id, $node->getRevisionId(), "$case: no new revision");
    }
  }

}
