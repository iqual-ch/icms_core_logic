<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\entity_browser\Entity\EntityBrowser;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Update 108008 lets the editor roles open the library browser (ICMS-866).
 */
#[Group('icms_core_logic')]
class LibraryBrowserPermissionUpdateTest extends KernelTestBase {

  private const string PERMISSION = 'access paragraphs_library_items entity browser pages';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'views', 'entity_browser'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';
  }

  /**
   * Only the two editor roles get the permission, and only once.
   */
  public function testEditorRolesGetThePermission(): void {
    $this->createBrowser();
    foreach (['content_editor', 'administrator_client', 'translation_manager'] as $id) {
      $this->createRole($id);
    }

    $message = icms_core_logic_update_108008();

    foreach (['content_editor', 'administrator_client'] as $id) {
      $role = $this->reload($id);
      $this->assertSame([self::PERMISSION, 'access user profiles'], $role->getPermissions(), $id);
      $this->assertContains('entity_browser.browser.paragraphs_library_items', $role->getDependencies()['config'] ?? []);
      $this->assertStringContainsString($id, $message);
    }
    $this->assertSame(['access user profiles'], $this->reload('translation_manager')->getPermissions(), 'Other roles are left alone.');
    $this->assertStringNotContainsString('translation_manager', $message);

    $this->assertStringStartsWith('No editor role needed', icms_core_logic_update_108008(), 'A second run changes nothing.');
  }

  /**
   * Missing roles and admin roles are skipped.
   */
  public function testMissingAndAdminRolesAreSkipped(): void {
    $this->createBrowser();
    $this->createRole('administrator_client', TRUE);

    $this->assertStringStartsWith('No editor role needed', icms_core_logic_update_108008());
    $this->assertNull(Role::load('content_editor'));
  }

  /**
   * Without the browser there is no permission to grant.
   */
  public function testWithoutBrowser(): void {
    $this->createRole('content_editor');
    $this->assertStringContainsString('does not exist', icms_core_logic_update_108008());
    $this->assertSame(['access user profiles'], $this->reload('content_editor')->getPermissions());
  }

  /**
   * Creates the Entity Browser of the paragraph library.
   */
  private function createBrowser(): void {
    EntityBrowser::create([
      'name' => 'paragraphs_library_items',
      'label' => 'Library items',
      'display' => 'modal',
      'display_configuration' => [],
      'selection_display' => 'no_display',
      'selection_display_configuration' => [],
      'widget_selector' => 'single',
      'widget_selector_configuration' => [],
      'widgets' => [],
    ])->save();
  }

  /**
   * Creates a role with one unrelated permission.
   */
  private function createRole(string $id, bool $is_admin = FALSE): void {
    $role = Role::create(['id' => $id, 'label' => $id, 'is_admin' => $is_admin]);
    if (!$is_admin) {
      $role->grantPermission('access user profiles');
    }
    $role->save();
  }

  /**
   * Loads a role as stored.
   */
  private function reload(string $id): RoleInterface {
    return $this->container->get('entity_type.manager')->getStorage('user_role')->loadUnchanged($id);
  }

}
