# ICMS Core Logic Module

This module contains update hooks and cross-bundle logic for ICMS core functionality.

## Purpose

- Handle structural changes via `hook_update_N()`
- Provide shared functionality needed across multiple bundles
- Provide Drush commands for code generation and project setup

## Drush Commands

### Post-deploy

Runs the ICMS post-deploy steps: warms the GraphQL schema for every enabled language,
then purges all cached HTTP responses. `scripts/post-deploy.sh` (scaffolded by
`iqual/drupal-nuxt-platform`) calls it from the Platform.sh `post_deploy` hook.

```bash
ddev drush icms:post-deploy
ddev drush icms:post-deploy --skip=purge   # schema warming only
ddev drush icms:warm-graphql-schema        # the warming step on its own
```

### Generate Project Translations Module

Generate a dedicated module for project-specific translations:

```bash
ddev drush icms:generate-translations-module
# or using alias
ddev drush icms-gen-trans
```

This creates `modules/custom/icms_project_translations` with:
- `translations/` directory for custom translation files (`.po` files)
- `texts/` directory for text snippets and copy
- Proper module structure with `.info.yml` file

After generation, enable the module:
```bash
ddev drush en icms_project_translations
```

## Protected Accounts

User 1 and every account with an admin role (`is_admin`) can only be edited, blocked,
cancelled, deleted, given or stripped of roles, or masqueraded as by another such account.
`administer users`, which the client admin role has, is not enough; viewing is unaffected.
Assigning an admin role through the actions of the people view needs the permission to assign
that role. The rule is in `ProtectedAccounts`. Code that changes an account has to check
access itself: entity access (`update`, `delete`) or field access (`edit`) both apply it.

## Link Autocomplete

A Linkit content matcher with **Group by bundle** applies its limit per content type, not to
all matches together, so a type with many entries (e.g. events) can't push the pages out of
the results. The shipped `content` profile has it turned on. The matcher class is
`Linkit\BundleLimitNodeMatcher`, swapped in by `icms_core_logic_linkit_matcher_alter()`.

## Hook Types

### Update Hooks
Run before config import. Use for schema changes, complex migrations.

```php
function icms_core_logic_update_108001() {
  \Drupal::service('icms_core_logic.update_config_installer')->installModules(['new_module']);
  return new TranslatableMarkup('Enabled new_module.');
}
```

`N` is the ICMS version plus a sequence (`108001` is the first 1.8 hook); see the
`icms-monorepo-logic-modules` skill.

## Deployment Workflow

Client projects update via:

```bash
composer update iqual/icms_core
drush updb          # Runs update hooks
drush cex           # Export config
drush cr            # Clear cache
```

## Bundle Logic Modules

Each bundle has a paired logic module (e.g., `icms_bundle_news_logic`) following the same pattern.

## Client Projects

Client projects should create feature-specific modules (e.g., `clientname_sso`, `clientname_newsletter`) rather than a single `*_logic` module.
