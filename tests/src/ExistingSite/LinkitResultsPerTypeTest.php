<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\ExistingSite;

use Drupal\Component\Serialization\Json;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use weitzman\DrupalTestTraits\ExistingSiteBase;

/**
 * The link autocomplete applies its limit per content type (ICMS-867).
 *
 * The linkit profile "content" matches every content type. With one limit for
 * all of them, a type with many matches (e.g. events) filled the results and
 * pages could not be found.
 *
 * @see \Drupal\icms_core_logic\Linkit\BundleLimitNodeMatcher
 */
#[Group('icms_core_logic')]
class LinkitResultsPerTypeTest extends ExistingSiteBase {

  /**
   * A page is found among more matches of another type than the limit.
   */
  public function testPageIsFoundAmongManyNodesOfAnotherType(): void {
    $token = $this->randomMachineName(12);
    $type = NodeType::create([
      'type' => strtolower($this->randomMachineName(16)),
      'name' => 'Event ' . $token,
    ]);
    $type->save();

    // Sorted by title, all of these come before the page.
    for ($i = 0; $i < 101; $i++) {
      $this->createNode(['type' => $type->id(), 'title' => sprintf('%s event %03d', $token, $i), 'status' => 1]);
    }
    $page = $this->createNode([
      'type' => 'icms_page',
      'title' => "$token page",
      'moderation_state' => 'published',
    ]);
    // Clean up the type after its nodes.
    $this->markEntityForCleanup($type);

    $this->drupalLogin($this->createUser(['access content']));
    $url = Url::fromRoute('linkit.autocomplete', ['linkit_profile_id' => 'content'], [
      'language' => \Drupal::languageManager()->getLanguage('de'),
      'query' => ['q' => $token],
    ]);
    $response = $this->drupalGet($url);
    $this->assertSession()->statusCodeEquals(200);

    $groups = [];
    foreach (Json::decode($response)['suggestions'] as $suggestion) {
      $groups[$suggestion['group']][] = $suggestion['label'];
    }
    // Grouped by content type, labelled in the site's language. The entity
    // type label depends on the installed interface translations.
    $content = (string) new TranslatableMarkup('Content', [], ['langcode' => 'de']);
    $page_group = "$content - Seite";
    $event_group = "$content - Event $token";
    $this->assertEqualsCanonicalizing([$page_group, $event_group], array_keys($groups), 'The results are grouped by content type.');
    $this->assertSame([$page->label()], $groups[$page_group], 'The page is found.');
    $this->assertCount(100, $groups[$event_group], 'The limit applies per content type.');
  }

}
