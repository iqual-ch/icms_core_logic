<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\Core\Datetime\Entity\DateFormat;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\Tests\content_moderation\Traits\ContentModerationTestTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;

/**
 * Scheduled publishing of moderated content (ICMS-786).
 *
 * @see icms_core_logic_entity_prepare_form()
 * @see _icms_core_logic_scheduler_transition_allowed()
 * @see icms_core_logic_post_update_scheduler_default_states()
 */
#[Group('icms_core_logic')]
class SchedulerModerationTest extends KernelTestBase {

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
    'scheduler_content_moderation_integration',
    'system',
    'text',
    'user',
    'views',
    'workflows',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installSchema('node', 'node_access');
    $this->installEntitySchema('node');
    $this->installEntitySchema('user');
    $this->installEntitySchema('content_moderation_state');
    $this->installConfig(['content_moderation', 'filter', 'node']);
    DateFormat::create(['id' => 'long', 'label' => 'Long', 'pattern' => 'l, F j, Y - H:i'])->save();

    foreach (['moderated', 'unmoderated'] as $type) {
      $node_type = NodeType::create(['type' => $type, 'name' => $type]);
      $node_type->setThirdPartySetting('scheduler', 'publish_enable', TRUE);
      $node_type->setThirdPartySetting('scheduler', 'unpublish_enable', TRUE);
      $node_type->save();
    }
    $workflow = $this->createEditorialWorkflow();
    $workflow->getTypePlugin()->addEntityTypeAndBundle('node', 'moderated');
    $workflow->save();

    // SCMI checks the transition permissions of the user saving the content.
    $this->setUpCurrentUser([], [], TRUE);
  }

  /**
   * The entity form preselects the default states and keeps chosen ones.
   */
  public function testFormDefaults(): void {
    $node = $this->prepareForm(Node::create(['type' => 'moderated', 'title' => 'New']));
    $this->assertSame('published', $node->get('publish_state')->value);
    $this->assertSame('archived', $node->get('unpublish_state')->value);
    $this->assertCount(0, $node->validate(), 'Preselected states without dates validate.');

    $node = $this->prepareForm(Node::create(['type' => 'moderated', 'title' => 'Chosen', 'unpublish_state' => 'draft']));
    $this->assertSame('draft', $node->get('unpublish_state')->value);

    // SCMI's widget stores '_none' for "- None -".
    $node = $this->prepareForm(Node::create(['type' => 'moderated', 'title' => 'None', 'publish_state' => '_none']));
    $this->assertSame('published', $node->get('publish_state')->value);

    $node = $this->prepareForm(Node::create(['type' => 'unmoderated', 'title' => 'Not moderated']));
    $this->assertTrue($node->get('publish_state')->isEmpty());
    $this->assertTrue($node->get('unpublish_state')->isEmpty());

    // No transition leads from draft to archived: SCMI reports it on save.
    $node = $this->prepareForm(Node::create(['type' => 'moderated', 'title' => 'Draft', 'moderation_state' => 'draft', 'unpublish_on' => strtotime('+1 day')]));
    $this->assertCount(1, $node->validate()->getByFields(['publish_state', 'unpublish_state']));
  }

  /**
   * Content SCMI cannot process is skipped without saving it.
   */
  public function testCronSkipsUnreachableStates(): void {
    $nodes = [
      'no state' => $this->createNode(['moderation_state' => 'published']),
      'no transition' => $this->createNode(['moderation_state' => 'draft', 'unpublish_state' => 'archived']),
    ];
    foreach ($nodes as $node) {
      $node->set('unpublish_on', strtotime('-1 hour'))->save();
    }
    $revisions = array_map(fn (NodeInterface $node) => $node->getRevisionId(), $nodes);

    $this->container->get('scheduler.manager')->unpublish();
    $this->container->get('scheduler.manager')->unpublish();

    foreach ($nodes as $case => $node) {
      $node = $this->reload($node);
      $this->assertFalse($node->get('unpublish_on')->isEmpty(), "$case: the date is kept.");
      $this->assertSame($revisions[$case], $node->getRevisionId(), "$case: the node is not saved.");
    }
  }

  /**
   * The post update gives content scheduled before SCMI the default states.
   */
  public function testPostUpdateFillsDefaultStates(): void {
    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';
    require_once dirname(__DIR__, 3) . '/icms_core_logic.post_update.php';
    $time = strtotime('+1 day');
    $nodes = [
      'draft' => $this->createNode(['moderation_state' => 'draft', 'publish_on' => $time, 'unpublish_on' => $time + 60]),
      'published' => $this->createNode(['moderation_state' => 'published', 'unpublish_on' => $time]),
      'none' => $this->createNode(['moderation_state' => 'draft', 'publish_on' => $time, 'publish_state' => '_none', 'unpublish_on' => $time + 60, 'unpublish_state' => '_none']),
      'unreachable' => $this->createNode(['moderation_state' => 'draft', 'unpublish_on' => $time]),
      'unscheduled' => $this->createNode(['moderation_state' => 'draft']),
    ];
    $revisions = array_map(fn (NodeInterface $node) => $node->getRevisionId(), $nodes);

    $this->assertSame('The scheduler_content_moderation_integration module was already installed.', icms_core_logic_update_108015());
    $sandbox = [];
    do {
      $message = icms_core_logic_post_update_scheduler_default_states($sandbox);
    } while ($sandbox['#finished'] < 1);
    $this->assertSame('Set the default scheduling state on 3 of 4 scheduled items.', $message);

    $expected = [
      'draft' => ['published', 'archived'],
      'published' => [NULL, 'archived'],
      'none' => ['published', 'archived'],
      'unreachable' => [NULL, NULL],
      'unscheduled' => [NULL, NULL],
    ];
    foreach ($expected as $case => [$publish_state, $unpublish_state]) {
      $node = $this->reload($nodes[$case]);
      $this->assertSame($publish_state, $node->get('publish_state')->value, "$case: publish state");
      $this->assertSame($unpublish_state, $node->get('unpublish_state')->value, "$case: unpublish state");
      $this->assertSame($revisions[$case], $node->getRevisionId(), "$case: no new revision");
    }
  }

  /**
   * Runs the entity form preparation hook on a node.
   */
  protected function prepareForm(NodeInterface $node): NodeInterface {
    icms_core_logic_entity_prepare_form($node, 'default', new FormState());
    return $node;
  }

  /**
   * Creates and saves a node of the moderated type.
   */
  protected function createNode(array $values): NodeInterface {
    $node = Node::create($values + ['type' => 'moderated', 'title' => $this->randomMachineName()]);
    $node->save();
    return $node;
  }

  /**
   * Reloads the latest revision of a node from storage.
   */
  protected function reload(NodeInterface $node): NodeInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $storage->resetCache([$node->id()]);
    return $storage->load($node->id());
  }

}
