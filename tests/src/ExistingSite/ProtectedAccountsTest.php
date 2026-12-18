<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\ExistingSite;

use Behat\Mink\Driver\BrowserKitDriver;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Site\Settings;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use weitzman\DrupalTestTraits\ExistingSiteBase;

/**
 * Tests that a client admin cannot change site administrators (ICMS-835).
 *
 * Uses the shipped roles and people view, as the protection must hold for the
 * combination of core, role_delegation, roleassign, views_bulk_edit,
 * masquerade and GraphQL that the product installs.
 *
 * @see \Drupal\icms_core_logic\ProtectedAccounts
 */
#[Group('icms_core_logic')]
class ProtectedAccountsTest extends ExistingSiteBase {

  /**
   * The client admin.
   */
  protected UserInterface $clientAdmin;

  /**
   * A site administrator, not user 1.
   */
  protected UserInterface $admin;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->clientAdmin = $this->createUserWithRoles(['administrator_client']);
    $this->admin = $this->createUserWithRoles(['administrator', 'content_editor']);
  }

  /**
   * Who may view, edit and cancel whose account.
   */
  public function testAccountAccess(): void {
    $root = User::load(1);
    $editor = $this->createUserWithRoles(['content_editor']);
    $other_admin = $this->createUserWithRoles(['administrator']);

    foreach ([$root, $this->admin] as $protected) {
      $this->assertTrue($protected->access('view', $this->clientAdmin));
      foreach ([$this->clientAdmin, $editor] as $account) {
        $this->assertFalse($protected->access('update', $account));
        $this->assertFalse($protected->access('delete', $account));
        foreach (['mail', 'pass', 'status', 'roles', 'role_change', 'field_user_first_name'] as $field) {
          $this->assertFalse($protected->get($field)->access('edit', $account), $field);
        }
      }
      foreach ([$root, $this->admin, $other_admin] as $account) {
        $this->assertTrue($protected->access('update', $account));
        $this->assertTrue($protected->access('delete', $account));
      }
    }

    // Other accounts and everyone's own are unaffected.
    $other_client_admin = $this->createUserWithRoles(['administrator_client']);
    foreach ([$editor, $other_client_admin, $this->clientAdmin] as $target) {
      $this->assertTrue($target->access('update', $this->clientAdmin));
      $this->assertTrue($target->access('delete', $this->clientAdmin));
    }
    $this->assertTrue($editor->access('update', $editor));
    $this->assertTrue($editor->get('pass')->access('edit', $editor));
  }

  /**
   * The access result varies by what the rule depends on.
   */
  public function testCacheability(): void {
    $result = $this->admin->access('update', $this->clientAdmin, TRUE);
    $this->assertTrue($result->isForbidden());
    $this->assertEqualsCanonicalizing(['user.is_super_user', 'user.roles'], array_intersect($result->getCacheContexts(), ['user.is_super_user', 'user.roles']));
    foreach (['user:' . $this->admin->id(), 'config:user.role.administrator', 'config:user.role.administrator_client'] as $tag) {
      $this->assertContains($tag, $result->getCacheTags());
    }

    // An unprotected account becomes protected with a role.
    $editor = $this->createUserWithRoles(['content_editor']);
    $this->assertContains('user:' . $editor->id(), $editor->access('update', $this->clientAdmin, TRUE)->getCacheTags());
    $editor->addRole('administrator')->save();
    \Drupal::entityTypeManager()->getAccessControlHandler('user')->resetCache();
    $this->assertFalse($editor->access('update', $this->clientAdmin));
  }

  /**
   * The pages of a protected account.
   */
  public function testPages(): void {
    $editor = $this->createUserWithRoles(['content_editor']);
    $this->drupalLogin($this->clientAdmin);

    foreach ([1, $this->admin->id()] as $uid) {
      $this->assertPageStatus("/user/$uid", 200);
      foreach (['edit', 'cancel', 'roles'] as $page) {
        $this->assertPageStatus("/user/$uid/$page", 403);
      }
    }
    $this->assertPageStatus('/user/' . $editor->id() . '/cancel', 200);
    $this->assertPageStatus('/user/' . $editor->id() . '/edit', 200);
    $this->assertSession()->elementExists('css', 'input[name="role_change[content_editor]"]');
    $this->assertSession()->elementNotExists('css', 'input[name$="[administrator]"]');

    // The client admin can't turn a role into an admin role either.
    foreach (['/admin/people/permissions', '/admin/people/roles', '/admin/people/role-settings', '/admin/people/roles/manage/administrator_client'] as $path) {
      $this->assertPageStatus($path, 403);
    }
  }

  /**
   * The bulk actions of the people view do not change protected accounts.
   */
  #[TestWith(['user_block_user_action'])]
  #[TestWith(['user_unblock_user_action'])]
  #[TestWith(['user_cancel_user_action'])]
  #[TestWith(['user_edit_action'])]
  #[TestWith(['user_add_role_action.translation_manager'])]
  #[TestWith(['user_remove_role_action.content_editor'])]
  #[TestWith(['user_remove_role_action.administrator'])]
  #[TestWith(['email_registration_update_username'])]
  #[TestWith(['realname_update_realname_action'])]
  public function testBulkActionsSkipProtectedAccounts(string $action): void {
    if ($action === 'user_unblock_user_action') {
      $this->admin->block()->save();
    }
    $before = $this->reload($this->admin)->toArray();
    $this->drupalLogin($this->clientAdmin);

    $this->runBulkAction($action, $this->admin);

    $this->assertSession()->pageTextContains('No access to execute');
    $this->assertEquals($before, $this->reload($this->admin)->toArray());
  }

  /**
   * The bulk actions still work on other accounts.
   */
  public function testBulkActionsOnOtherAccounts(): void {
    $editor = $this->createUserWithRoles(['content_editor']);
    $this->drupalLogin($this->clientAdmin);

    $this->runBulkAction('user_block_user_action', $editor);
    $this->assertTrue($this->reload($editor)->isBlocked());
    $this->runBulkAction('user_add_role_action.translation_manager', $editor);
    $this->assertTrue($this->reload($editor)->hasRole('translation_manager'));
    $this->runBulkAction('user_remove_role_action.content_editor', $editor);
    $this->assertFalse($this->reload($editor)->hasRole('content_editor'));
    $this->runBulkAction('user_cancel_user_action', $editor);
    $this->assertSession()->pageTextContains('Are you sure you want to cancel these user accounts?');
  }

  /**
   * A client admin cannot give anyone an admin role.
   */
  public function testClientAdminCannotGrantAdminRole(): void {
    $editor = $this->createUserWithRoles(['content_editor']);
    $this->drupalLogin($this->clientAdmin);

    foreach ([$this->clientAdmin, $editor] as $target) {
      $this->runBulkAction('user_add_role_action.administrator', $target);
      $this->assertFalse($this->reload($target)->hasRole('administrator'));
    }
  }

  /**
   * A site administrator can use the same actions on another one.
   */
  public function testAdministratorCanManageAdministrators(): void {
    $this->drupalLogin($this->createUserWithRoles(['administrator']));

    $this->runBulkAction('user_remove_role_action.administrator', $this->admin);
    $this->assertFalse($this->reload($this->admin)->hasRole('administrator'));
    $this->runBulkAction('user_add_role_action.administrator', $this->admin);
    $this->assertTrue($this->reload($this->admin)->hasRole('administrator'));
    $this->runBulkAction('user_block_user_action', $this->admin);
    $this->assertTrue($this->reload($this->admin)->isBlocked());
  }

  /**
   * The role form of users who may assign roles but not administer users.
   */
  public function testRoleForm(): void {
    $editor = $this->createUserWithRoles(['content_editor']);
    $this->drupalLogin($this->createUser(['assign content_editor role', 'access user profiles']));

    $this->assertPageStatus('/user/' . $editor->id() . '/roles', 200);
    $this->assertPageStatus('/user/' . $this->admin->id() . '/roles', 403);
    $this->assertPageStatus('/user/1/roles', 403);
  }

  /**
   * The GraphQL mutation does not change a protected account's password.
   */
  #[TestWith(['administrator_client'])]
  #[TestWith(['content_editor'])]
  public function testPasswordMutation(string $role): void {
    $this->drupalLogin($this->createUserWithRoles([$role]));
    $hash = $this->reload($this->admin)->getPassword();

    $result = $this->changePasswordThroughGraphql($this->admin);

    $this->assertSame('Access denied', $result['error'] ?? NULL, print_r($result, TRUE));
    $this->assertSame($hash, $this->reload($this->admin)->getPassword());
  }

  /**
   * Nobody but site administrators masquerades as one.
   */
  public function testMasquerade(): void {
    $masquerader = $this->createUser(['masquerade as any user', 'masquerade as super user']);
    $editor = $this->createUserWithRoles(['content_editor']);

    foreach ([$this->clientAdmin, $masquerader] as $account) {
      $this->setCurrentUser($account);
      $this->assertFalse(masquerade_target_user_access($this->admin));
      $this->assertFalse(masquerade_target_user_access(User::load(1)));
      $this->assertTrue(masquerade_target_user_access($editor));
    }
    $this->setCurrentUser($this->createUserWithRoles(['administrator']));
    $this->assertTrue(masquerade_target_user_access($this->admin));
  }

  /**
   * Creates a user with existing roles, as stored.
   *
   * @param string[] $roles
   *   The role IDs.
   */
  private function createUserWithRoles(array $roles): UserInterface {
    // The names are required, so validation fails without them.
    $user = $this->createUser([], NULL, FALSE, ['field_user_first_name' => 'First', 'field_user_last_name' => 'Last']);
    assert($user instanceof UserInterface);
    foreach ($roles as $role) {
      $user->addRole($role);
    }
    $user->save();
    return $user;
  }

  /**
   * Runs an action on one account in the people view.
   */
  private function runBulkAction(string $action, UserInterface $target): void {
    $this->drupalGet('/admin/people', ['query' => ['user' => $target->getEmail()]]);
    $this->assertSession()->elementsCount('css', 'input[name^="user_bulk_form["]', 1);
    $this->assertSession()->elementExists('css', 'a[href*="/user/' . $target->id() . '"]');
    $this->getSession()->getPage()->find('css', 'input[name^="user_bulk_form["]')->check();
    $this->getSession()->getPage()->selectFieldOption('action', $action);
    $this->getSession()->getPage()->find('css', 'input[type="submit"][value="Apply to selected items"]')->press();
    $this->assertSame(200, $this->getSession()->getStatusCode());
  }

  /**
   * Sends the userPasswordChange mutation as the logged-in user.
   *
   * @return array
   *   The result of the mutation.
   */
  private function changePasswordThroughGraphql(UserInterface $target): array {
    $driver = $this->getSession()->getDriver();
    assert($driver instanceof BrowserKitDriver);
    $driver->getClient()->request('POST', $this->buildUrl('/graphql'), [], [], [
      'CONTENT_TYPE' => 'application/json',
      'HTTP_X_DRUPAL_GRAPHQL_TOKEN' => (string) Settings::get('access_graphql.token'),
    ], (string) json_encode([
      'query' => 'mutation ($id: ID!) { userPasswordChange(id: $id, newPassword: "new-password", currentPassword: "wrong") { success error } }',
      'variables' => ['id' => $target->id()],
    ]));
    $response = json_decode($this->getSession()->getPage()->getContent(), TRUE);
    return $response['data']['userPasswordChange'] ?? ['response' => $response];
  }

  /**
   * Asserts the status code of a page.
   */
  private function assertPageStatus(string $path, int $status): void {
    $this->drupalGet($path);
    $this->assertSame($status, $this->getSession()->getStatusCode(), $path);
  }

  /**
   * Loads the stored state of an account.
   */
  private function reload(AccountInterface $account): UserInterface {
    $user = \Drupal::entityTypeManager()->getStorage('user')->loadUnchanged($account->id());
    assert($user instanceof UserInterface);
    return $user;
  }

}
