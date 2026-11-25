# Localization

English is the source and fallback language; Arabic ships at launch. Every visible
string uses a stable key — no literal display text in Blade, Vue, API responses,
emails, or enums.

## Catalogs

| File | Used by |
|---|---|
| `lang/{locale}/ui.php` | Blade chrome: navigation, language controls, common actions |
| `lang/{locale}/auth.php` | Sign-in pages (plus framework keys) |
| `lang/{locale}/account.php` | Account settings |
| `lang/{locale}/admin.php` | Administration |
| `lang/{locale}/public.php` | Public pages |
| `lang/{locale}/legal.php` | Privacy, terms, cookies and refunds (placeholders; section order follows English) |
| `lang/{locale}/app.php` | **Vue app** (exported) |
| `lang/{locale}/errors.php` | **API error codes** (exported) |
| `lang/{locale}/validation.php` | Validation (exported; base from laravel-lang) |
| `lang/{locale}/extension.php` | **Chrome extension popup** (exported with `errors` to `extension/src/i18n/catalogs`) |
| `lang/ar.json` | laravel-lang strings for framework notifications (e.g. password reset) |

Keys look like `area.item.detail` (`app.home.signed_in_as`).

## Shared messages (aliases)

`config/translation_aliases.php` can map one key to another (`'group.key' => 'group.shared_key'`),
so two places read, and staff edit, one message. The starter ships with no aliases; every key has
its own text. Leave an alias's own slot out of the language files (or set it to `null`): the loader
fills it in for Blade, dynamic lookups and client catalogs, and the admin inventory shows the shared
entry once.

## Choosing the language

`App\Http\Middleware\SetLocale`, in order:

1. The account's saved `users.locale`.
2. The visitor's explicit choice in the session (`POST /locale`, `PUT /api/v1/locale`).
3. API only: the `X-Locale` header (clients before sign-in).
4. The site's main language (`SAAS_DEFAULT_LOCALE`, English by default).

A browser that prefers another active language gets a **suggestion banner** in that
language; the site never switches silently. `<html lang dir>` comes from the
`locales` table (`direction`). Notifications use `User::preferredLocale()`.

## Active languages are data

The `locales` table holds `code`, names, `direction`, `plural_forms`, `is_active`.
Activating a row makes the language selectable on the site, in the Vue app, and in
`/api/v1/catalogs/{code}` — no code change. Untranslated keys fall back to English.

## Admin translation workflow (`/admin/translations`)

English is the canonical source and is edited only in `lang/en/*.php` (code review, Git).
Every other language is translated in the admin:

1. **Add a language** (`translations.publish`): code, names, direction, plural-form
   count. It starts hidden.
2. **Translate** (`translations.edit`): the editor lists every English source string by
   section, with filters for untranslated strings and unpublished drafts. Saving creates
   **drafts**, which are not live yet. JSON import also creates drafts; export downloads
   the current strings.
3. **Validation** runs on save and again on publish (`App\Localization\TranslationRules`):
   placeholders must match English, plural strings need the language's number of
   forms, English non-plural strings may not gain `|`, and app/error/validation strings
   must be expressible in vue-i18n.
4. **Preview** (`translations.edit`): view the site in a hidden language; a banner offers
   *Stop preview*. Accounts without translation rights never get a preview.
5. **Publish** (`translations.publish`): all drafts become a new immutable version in
   `translation_publications` (a full snapshot of overrides). It is live immediately.
6. **Restore**: publishes an older snapshot as a new version; history is never rewritten.
7. **Activate** the language so visitors can choose it.

At runtime `App\Localization\PublishedTranslationLoader` layers the live publication over
the language files (cached as arrays, flushed on publish). Because the Vue catalogs and
`/api/v1/catalogs/{locale}` go through the same loader, their version changes on
publish and clients fetch the new catalog. Every step is audited.

Committed `lang/ar/*.php` stays the baseline. To bring published Arabic edits into the
repository, export them and update the files in a normal commit.

## Missing translations

`App\Localization\Translator` records any key shown in English because the requested
locale lacks it (`missing_translations`: locale, key, occurrences, first/last seen).
Writes are batched at request end and never break a page. The admin overview shows
the count.

## Vue catalogs

`CatalogService` converts the client groups (`app`, `errors`, `validation`;
`config/saas.php`) to vue-i18n syntax:

- `:name` → `{name}`
- vue-i18n syntax characters `{ } @ $ |` are escaped as literals (`{'@'}`)
- plurals `one|other` → `one | other`, forms in **CLDR order**
  (`zero|one|two|few|many|other`, only those the locale uses — English 2, Arabic 6).
  The Vue app selects forms with `Intl.PluralRules`, which matches Laravel's
  selector for en and ar.

Not expressible in vue-i18n, so rejected by `translations:check` in client groups:
interval plurals (`{0} none|[1,*] some`) and case-changing placeholders (`:Name`).

`php artisan catalog:export` writes the bundled offline fallbacks
`resources/app/src/i18n/catalogs/{en,ar}.json` (committed). At start-up the app
compares the bundled version with the server's and fetches
`/api/v1/catalogs/{locale}` (JSON data, ETag-cached) if they differ.

## Checks

```bash
php artisan translations:check        # missing keys, placeholder and plural-count mismatches
php artisan catalog:export --check    # bundled Vue catalogs match lang/ files
```

Both run in CI and in `tests/Feature/TranslationConsistencyTest.php`.

## Writing Arabic

- The product's name: write `:brand` in any translation. The server fills it in from Admin >
  Branding (or `SAAS_NAME_EN` / `SAAS_NAME_AR`), and `catalog:export` writes it into the Vue and
  extension catalogs, so renaming the product needs no translation edits. Arabic prefixes attach
  with a tatweel (`بـ:brand`, `لـ:brand`).
- Use logical Tailwind utilities (`ms-`, `me-`, `ps-`, `pe-`, `start-`, `end-`, `text-start`);
  never `ml-` / `mr-` / `left-` / `right-`.
- Keep emails, URLs and codes left-to-right inside RTL pages (`dir="ltr"` on those inputs).
- No emoji or decorative symbols in website, app, admin or email text; the Telegram and WhatsApp
  bots may use them.
