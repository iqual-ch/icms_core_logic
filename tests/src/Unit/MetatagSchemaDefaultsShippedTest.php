<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards the shipped metatag defaults against the old JSON-LD values.
 *
 * The author must not link to the node author's /user/N page and inLanguage
 * must be a language code, not a language name. The update hook only fixes
 * existing projects; this keeps new defaults from reintroducing the values.
 */
#[Group('icms_core_logic')]
class MetatagSchemaDefaultsShippedTest extends UnitTestCase {

  /**
   * No shipped metatag default uses the node author or the language name.
   */
  public function testShippedDefaultsAvoidOldJsonLdValues(): void {
    // The package is installed standalone in client projects, where the
    // monorepo paths below do not exist.
    $drupal = dirname(__DIR__, 5);
    $files = array_merge(
      glob($drupal . '/config/default/metatag.metatag_defaults.*.yml') ?: [],
      glob($drupal . '/packages/*/config/metatag.metatag_defaults.*.yml') ?: [],
    );
    if (!$files) {
      $this->markTestSkipped('The shipped metatag defaults of the monorepo are not present.');
    }

    $violations = [];
    foreach ($files as $file) {
      $content = (string) file_get_contents($file);
      foreach (['[node:author', '[language:name]'] as $token) {
        if (str_contains($content, $token)) {
          $violations[] = basename($file) . ' contains ' . $token;
        }
      }
    }
    $this->assertSame([], $violations, 'Shipped metatag defaults use the organisation as author and a language code for inLanguage.');
  }

}
