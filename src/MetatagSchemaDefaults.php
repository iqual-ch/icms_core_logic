<?php

declare(strict_types=1);

namespace Drupal\icms_core_logic;

use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Corrects the JSON-LD author and language of the shipped metatag defaults.
 *
 * Values are replaced only when they are byte-identical to the old shipped
 * default. Anything else was customised by a project and is not ours to
 * touch.
 */
final class MetatagSchemaDefaults {

  /**
   * The old shipped author: a Person linking to the /user/N page.
   */
  public const OLD_AUTHOR = 'a:4:{s:5:"@type";s:6:"Person";s:3:"@id";s:17:"[node:author:url]";s:4:"name";s:26:"[node:author:display-name]";s:3:"url";s:17:"[node:author:url]";}';

  /**
   * The new shipped author: the organisation, same as the publisher.
   */
  public const NEW_AUTHOR = 'a:4:{s:5:"@type";s:12:"Organization";s:3:"@id";s:10:"[site:url]";s:4:"name";s:11:"[site:name]";s:3:"url";s:10:"[site:url]";}';

  /**
   * The old shipped inLanguage value (a language name such as "Deutsch").
   */
  public const OLD_LANGUAGE = '[language:name]';

  /**
   * The new shipped inLanguage value (a BCP 47 code such as "de").
   */
  public const NEW_LANGUAGE = '[language:langcode]';

  /**
   * Tag name => [old value, new value].
   */
  public const REPLACEMENTS = [
    'schema_web_page_in_language' => [self::OLD_LANGUAGE, self::NEW_LANGUAGE],
    'schema_web_page_author' => [self::OLD_AUTHOR, self::NEW_AUTHOR],
    'schema_article_author' => [self::OLD_AUTHOR, self::NEW_AUTHOR],
  ];

  /**
   * Replaces the old defaults in all metatag defaults config objects.
   *
   * @return string[]
   *   The names of the config objects that changed.
   */
  public static function migrate(ConfigFactoryInterface $config_factory): array {
    $changed = [];
    foreach ($config_factory->listAll('metatag.metatag_defaults.') as $name) {
      // Editable configs ignore overrides, so only stored values are compared.
      $config = $config_factory->getEditable($name);
      $dirty = FALSE;
      foreach (self::REPLACEMENTS as $tag => [$old, $new]) {
        if ($config->get('tags.' . $tag) === $old) {
          $config->set('tags.' . $tag, $new);
          $dirty = TRUE;
        }
      }
      if ($dirty) {
        $config->save();
        $changed[] = $name;
      }
    }
    return $changed;
  }

}
