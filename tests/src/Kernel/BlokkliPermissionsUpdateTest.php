<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Update 108004 keeps the blökkli features of editors on blökkli 2 (ICMS-821).
 */
#[Group('icms_core_logic')]
class BlokkliPermissionsUpdateTest extends KernelTestBase {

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
    'filter',
    'text',
    'comment',
    'entity_reference_revisions',
    'paragraphs',
    'paragraphs_blokkli',
    'paragraphs_blokkli_comment',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['filter', 'paragraphs_blokkli_comment']);
    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';
  }

  /**
   * Roles get the blökkli 2 permissions matching what they could do before.
   */
  public function testPermissionsFollowFormerAccess(): void {
    $editor = $this->createRole('editor', [
      'edit paragraphs blokkli edit state',
      'view paragraphs blokkli edit state',
      'post comments',
      'access comments',
    ]);
    $reviewer = $this->createRole('reviewer', [
      'view paragraphs blokkli edit state',
      'access comments',
    ]);
    $silent_editor = $this->createRole('silent_editor', [
      'edit paragraphs blokkli edit state',
    ]);
    $visitor = $this->createRole('visitor', ['access comments']);

    $message = icms_core_logic_update_108004();

    $editor = $this->reload($editor);
    foreach (['view any blokkli entity label', 'post blokkli comments', 'use text format blokkli_comment', 'view blokkli comments'] as $permission) {
      $this->assertTrue($editor->hasPermission($permission), "Editors get '$permission'.");
    }
    $this->assertContains('filter.format.blokkli_comment', $editor->getDependencies()['config'] ?? []);

    $reviewer = $this->reload($reviewer);
    $this->assertTrue($reviewer->hasPermission('view blokkli comments'));
    $this->assertFalse($reviewer->hasPermission('post blokkli comments'), 'Reviewers only read comments.');
    $this->assertFalse($reviewer->hasPermission('view any blokkli entity label'), 'Reviewers cannot edit, so they do not switch pages.');

    $silent_editor = $this->reload($silent_editor);
    $this->assertTrue($silent_editor->hasPermission('view any blokkli entity label'));
    $this->assertFalse($silent_editor->hasPermission('post blokkli comments'), 'Editors without comment access get no comment permissions.');

    $this->assertSame(['access comments'], $this->reload($visitor)->getPermissions(), 'Roles without blökkli access are left alone.');
    $this->assertStringContainsString('editor (', $message);

    $this->assertSame('No role needed the blökkli 2.0 permissions.', icms_core_logic_update_108004(), 'A second run changes nothing.');
  }

  /**
   * Without the comment module only the page list permission is granted.
   */
  public function testWithoutCommentModule(): void {
    $this->installEntitySchema('blokkli_comment');
    $this->installSchema('user', ['users_data']);
    $this->container->get('entity_type.manager')->getStorage('filter_format')->load('blokkli_comment')->delete();
    $this->container->get('module_installer')->uninstall(['paragraphs_blokkli_comment']);
    $editor = $this->createRole('editor', [
      'edit paragraphs blokkli edit state',
      'post comments',
    ]);

    icms_core_logic_update_108004();

    $this->assertSame(
      ['edit paragraphs blokkli edit state', 'post comments', 'view any blokkli entity label'],
      $this->reload($editor)->getPermissions(),
    );
  }

  /**
   * Creates a role with permissions.
   */
  protected function createRole(string $id, array $permissions): RoleInterface {
    $role = Role::create(['id' => $id, 'label' => $id]);
    foreach ($permissions as $permission) {
      $role->grantPermission($permission);
    }
    $role->save();
    return $role;
  }

  /**
   * Loads a role as stored.
   */
  protected function reload(RoleInterface $role): RoleInterface {
    return $this->container->get('entity_type.manager')->getStorage('user_role')->loadUnchanged($role->id());
  }

}
