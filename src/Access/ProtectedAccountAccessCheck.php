<?php

declare(strict_types=1);

namespace Drupal\icms_core_logic\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Routing\Access\AccessInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\icms_core_logic\ProtectedAccounts;
use Drupal\user\UserInterface;

/**
 * Keeps protected accounts off routes that don't check access to the account.
 *
 * @see \Drupal\icms_core_logic\Routing\RouteSubscriber
 */
class ProtectedAccountAccessCheck implements AccessInterface {

  public function __construct(
    protected ProtectedAccounts $protectedAccounts,
  ) {}

  /**
   * Checks access; allowed unless the rule forbids it, as checks are AND-ed.
   */
  public function access(UserInterface $user, AccountInterface $account): AccessResultInterface {
    $result = $this->protectedAccounts->checkChange($user, $account);
    return $result->isForbidden() ? $result : AccessResult::allowed()->addCacheableDependency($result);
  }

}
