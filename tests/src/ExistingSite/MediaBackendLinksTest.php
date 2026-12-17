<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\ExistingSite;

use Drupal\file\Entity\File;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use weitzman\DrupalTestTraits\ExistingSiteBase;

/**
 * Media links in the backend stay in the backend (ICMS-843).
 *
 * The canonical URL of a media item is its file (ICMS-641).
 *
 * @see _icms_core_logic_media_back_link()
 */
#[Group('icms_core_logic')]
class MediaBackendLinksTest extends ExistingSiteBase {

  private const string BACK_LINK = '.gin-breadcrumb__item:first-child a';

  /**
   * The overview links names to the edit form, also without a file.
   */
  public function testOverviewLinksToTheEditForm(): void {
    $items = [$this->createDocument(), $this->createRemoteVideo()];
    $this->drupalLogin($this->createEditor());

    foreach ($items as $media) {
      $this->drupalGet('/admin/content/media', ['query' => ['name' => $media->label()]]);
      $this->assertSession()->statusCodeEquals(200);
      $this->assertSame($this->getPath($media, 'edit-form'), $this->getNameLink($media));

      $this->clickLink($media->label());
      $this->assertSession()->statusCodeEquals(200);
      $this->assertSession()->fieldValueEquals('name[0][value]', $media->label());
    }
  }

  /**
   * The scheduled media listing links to the edit form as well.
   */
  public function testScheduledListingLinksToTheEditForm(): void {
    $media = $this->createDocument();
    if (!$media->hasField('publish_on')) {
      $this->markTestSkipped('Media cannot be scheduled.');
    }
    $media->set('publish_on', \Drupal::time()->getRequestTime() + 86400)->setUnpublished()->save();

    $user = $this->createEditor();
    $user->addRole($this->createRole(['view scheduled media']))->save();
    $this->drupalLogin($user);
    $this->drupalGet('/admin/content/media/scheduled', ['query' => ['name' => $media->label()]]);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame($this->getPath($media, 'edit-form'), $this->getNameLink($media));
  }

  /**
   * A translation links to its own edit form.
   */
  public function testOverviewKeepsTheLanguage(): void {
    $langcode = $this->getOtherLangcode();
    $media = $this->createDocument();
    $translation = $media->addTranslation($langcode, ['name' => $this->randomMachineName()] + $media->toArray());
    $translation->save();

    $this->drupalLogin($this->createEditor());
    $this->drupalGet('/admin/content/media', ['query' => ['name' => $translation->label(), 'langcode' => 'All']]);
    $this->assertSame($this->getPath($translation, 'edit-form'), $this->getNameLink($translation));
  }

  /**
   * Users who may not edit an item see its name without a link.
   */
  public function testNameIsNotLinkedWithoutEditAccess(): void {
    $media = $this->createDocument();
    $this->drupalLogin($this->createUser(['access media overview', 'view media', 'access administration pages', 'view the administration theme']));

    $this->drupalGet('/admin/content/media', ['query' => ['name' => $media->label()]]);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementTextContains('css', 'td.views-field-name', $media->label());
    $this->assertNull($this->getNameLink($media));
  }

  /**
   * The back link of the media forms leads to the overview.
   */
  public function testBackLinkLeadsToTheOverview(): void {
    $editor = $this->createEditor();
    $media = $this->createDocument();
    $media->setOwner($editor)->save();
    $this->drupalLogin($editor);

    foreach (['edit-form', 'delete-form'] as $template) {
      $this->drupalGet($media->toUrl($template));
      $this->assertSession()->statusCodeEquals(200);
      $link = $this->assertSession()->elementExists('css', self::BACK_LINK);
      $this->assertStringEndsWith('/admin/content/media', (string) $link->getAttribute('href'), $template);
    }

    $link->click();
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', '.view-id-media');
  }

  /**
   * Without access to the overview the back link leads to the front page.
   */
  public function testBackLinkWithoutOverviewAccess(): void {
    $media = $this->createDocument();
    $this->drupalLogin($this->createUser(['access navigation', 'update any media', 'view media', 'access administration pages', 'view the administration theme']));

    $this->drupalGet($media->toUrl('edit-form'));
    $this->assertSession()->statusCodeEquals(200);
    $href = (string) $this->assertSession()->elementExists('css', self::BACK_LINK)->getAttribute('href');
    $this->assertStringNotContainsString('/admin/content/media', $href);
    $this->assertStringNotContainsString('/media/' . $media->id(), $href);
  }

  /**
   * Creates a user with the shipped editor role.
   */
  private function createEditor(): UserInterface {
    $user = $this->createUser();
    $user->addRole('content_editor')->save();
    return $user;
  }

  /**
   * Creates a document with a file.
   */
  private function createDocument(): MediaInterface {
    $uri = 'public://' . $this->randomMachineName() . '.txt';
    file_put_contents($uri, 'ICMS-843');
    $file = File::create(['uri' => $uri, 'status' => 1]);
    $file->save();
    $this->markEntityForCleanup($file);
    return $this->createItem(['bundle' => 'document', 'field_media_document' => $file->id()]);
  }

  /**
   * Creates a remote video, which has no file.
   */
  private function createRemoteVideo(): MediaInterface {
    return $this->createItem(['bundle' => 'remote_video', 'field_media_oembed_video' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']);
  }

  /**
   * Creates a published media item with a random name.
   */
  private function createItem(array $values): MediaInterface {
    $media = Media::create($values + ['name' => $this->randomMachineName(), 'status' => 1]);
    $media->save();
    $this->markEntityForCleanup($media);
    return $media;
  }

  /**
   * A language of the site other than the default one.
   */
  private function getOtherLangcode(): string {
    $default = \Drupal::languageManager()->getDefaultLanguage()->getId();
    foreach (ConfigurableLanguage::loadMultiple() as $language) {
      if (!$language->isLocked() && $language->id() !== $default) {
        return $language->id();
      }
    }
    $this->markTestSkipped('The site has one language.');
  }

  /**
   * The path of a media link template, in the language of the translation.
   */
  private function getPath(MediaInterface $media, string $template): string {
    return (string) parse_url($media->toUrl($template)->setAbsolute()->toString(), PHP_URL_PATH);
  }

  /**
   * The path the name of a media item links to in the current listing.
   */
  private function getNameLink(MediaInterface $media): ?string {
    $link = $this->getSession()->getPage()->find('named', ['link', $media->label()]);
    return $link ? (string) $link->getAttribute('href') : NULL;
  }

}
