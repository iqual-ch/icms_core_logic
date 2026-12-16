<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\ExistingSite;

use Drupal\Component\Utility\UrlHelper;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use weitzman\DrupalTestTraits\ExistingSiteBase;

/**
 * Tests which backend pages leave a frame they are loaded in.
 *
 * @see icms_core_logic_page_attachments()
 */
#[Group('icms_core_logic')]
class FrameBustTest extends ExistingSiteBase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->assertStringStartsWith('backend.', (string) parse_url($this->baseUrl, PHP_URL_HOST), 'The library is only attached on the backend domain.');

    $this->drupalLogin($this->createUser([
      'access administration pages',
      'access content overview',
      'access paragraphs_library_items entity browser pages',
      'create icms_page content',
    ]));
  }

  /**
   * The Entity Browser modal of the node form stays in its iframe (ICMS-866).
   */
  public function testEntityBrowserModalStaysFramed(): void {
    $this->drupalGet('/entity-browser/modal/paragraphs_library_items');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', 'form.entity-browser-form');
    $this->assertNotContains('icms_core_logic/frame_bust', $this->getPageLibraries());
  }

  /**
   * The shipped editor roles can open the library in the node form.
   */
  #[TestWith(['content_editor'])]
  #[TestWith(['administrator_client'])]
  public function testEditorRolesCanOpenTheLibrary(string $role): void {
    $user = $this->createUser();
    $user->addRole($role)->save();
    $this->drupalLogin($user);

    $this->drupalGet('/entity-browser/modal/paragraphs_library_items');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', 'form.entity-browser-form');
    $this->assertNotContains('icms_core_logic/frame_bust', $this->getPageLibraries());
  }

  /**
   * Other backend pages still leave the site shell.
   */
  public function testBackendPagesLeaveTheFrame(): void {
    foreach (['/admin/content', '/node/add/icms_page'] as $path) {
      $this->drupalGet($path);
      $this->assertSession()->statusCodeEquals(200);
      $this->assertContains('icms_core_logic/frame_bust', $this->getPageLibraries(), $path);
    }
  }

  /**
   * Access denied pages are treated like the page that was requested.
   */
  public function testAccessDeniedPages(): void {
    $this->drupalLogin($this->createUser(['access administration pages']));

    // The error pages share a route, so request both kinds before and after.
    foreach (['/admin/people', '/entity-browser/modal/paragraphs_library_items', '/admin/people'] as $path) {
      $this->drupalGet($path);
      $this->assertSession()->statusCodeEquals(403);
      $this->assertSame(
        $path === '/admin/people',
        in_array('icms_core_logic/frame_bust', $this->getPageLibraries(), TRUE),
        $path
      );
    }
  }

  /**
   * The libraries of the current page, independent of asset aggregation.
   *
   * @return string[]
   *   The library names Drupal's Ajax page state lists.
   */
  private function getPageLibraries(): array {
    $json = $this->assertSession()->elementExists('css', 'script[data-drupal-selector="drupal-settings-json"]')->getHtml();
    $settings = json_decode($json, TRUE, flags: JSON_THROW_ON_ERROR);
    $this->assertNotEmpty($settings['ajaxPageState']['libraries'] ?? '', 'The page lists its libraries.');
    return explode(',', UrlHelper::uncompressQueryParameter($settings['ajaxPageState']['libraries']));
  }

}
