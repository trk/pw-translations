# ProcessWire Core Translations (`pw-translations`)

> **Documentation:** [docs.totoglu.com/pw-translations/](https://docs.totoglu.com/pw-translations/)

Version-tracked, multi-language localization repository and CLI toolchain for **ProcessWire 3.x** core (`wire/`).

Each language directory (`tr/`, `de/`, `fr/`, ...) stores pure ProcessWire `LanguageTranslator` textdomain JSON files and compiles into a flat, ready-to-upload `<lang>.zip` archive on every GitHub Release.

---

## Language Status

- **Base Catalog (`en/`):** ProcessWire `3.0.278` — **215** textdomains, **4,765** phrases
- **Current Release (`translations.json`):** `3.0.278`

| Code | Language | Native Name | ProcessWire Version | Pack Version | Coverage | Phrases | Download |
| :--- | :--- | :--- | :--- | :--- | ---: | ---: | :--- |
| `en` | English (Base) | English | `3.0.278` | `3.0.278` | 100.00% | 4,765 / 4,765 | Source catalog |
| `de` | German | Deutsch | `3.0.278` | `3.0.278` | 100.00% | 4,765 / 4,765 | `de.zip` |
| `es` | Spanish | Español | `3.0.278` | `3.0.278` | 100.00% | 4,765 / 4,765 | `es.zip` |
| `fr` | French | Français | `3.0.278` | `3.0.278` | 100.00% | 4,765 / 4,765 | `fr.zip` |
| `ru` | Russian | Русский | `3.0.278` | `3.0.278` | 100.00% | 4,765 / 4,765 | `ru.zip` |
| `tr` | Turkish | Türkçe | `3.0.278` | `3.0.278` | 100.00% | 4,765 / 4,765 | `tr.zip` |

> Live statistics and per-language ProcessWire version targets are tracked canonically in [`translations.json`](translations.json). Run `php bin/pw-translate status` at any time for an up-to-date summary.

---

## Installation in ProcessWire

1. Download the desired `<lang>.zip` (for example, `tr.zip`) from the [GitHub Releases](https://github.com/trk/pw-translations/releases) page, or build it locally with `php bin/pw-translate build`.
2. In the ProcessWire Admin, ensure the core **Languages Support** (`LanguageSupport`) module is installed under **Modules > Core > Language**.
3. Go to **Setup > Languages** and open (or create) your target language page (for example, `tr`).
4. Upload `<lang>.zip` directly into the **Core Translation Files** (`language_files`) field. ProcessWire automatically extracts all flat `wire--*.json` files.
5. Click **Save**.

---

## Repository Structure & Version Tracking

```text
pw-translations/
├── translations.json        # Single source of truth: release version, base PW version, per-language versions & stats
├── glossary.json            # Canonical ProcessWire terminology registry (do-not-translate IDs + locked per-language terms)
├── bin/pw-translate         # Standalone pure-PHP CLI (PHP 8.2+, zero Composer/database dependencies)
├── src/                     # WireExtractor, PackRepository, PackAnalyzer, PackValidator, PackBuilder
├── en/                      # Base English catalog extracted from ProcessWire wire/ (includes line numbers & metadata)
│   └── wire--*.json
├── tr/                      # Turkish language pack (pure ProcessWire LanguageTranslator JSON)
│   └── wire--*.json
├── dist/                    # Gitignored build outputs (<lang>.zip + checksums.sha256)
└── .github/                 # CI validation, automated GitHub Releases, issue & PR templates
```

### How Versions Are Tracked (`translations.json`)

- **`release`**: Repository release version (e.g. `"3.0.278"` or `"3.0.278-1"` for a translation-only revision). Pushing a new `"release"` value in `translations.json` to `main` automatically tags `v<release>`, builds `<lang>.zip` for every registered language, and publishes a GitHub Release with all `.zip` assets and `checksums.sha256`.
- **`base.processwire_version`**: ProcessWire `wire/` version currently extracted into `en/`.
- **`languages.<lang>.processwire_version`**: ProcessWire core version that `<lang>/` is translated up to.
- **`languages.<lang>.pack_version`**: Pack version for `<lang>` (normally aligned with `processwire_version`).

### Base (`en/`) vs. Target (`<lang>/`) JSON Format

- **`en/wire--*.json`** stores ProcessWire textdomains enriched with source metadata (`text`, `line`, optional `lines`, `context`, `plural`, `comment`, `alternates`) so translators and AI agents always have exact source context.
- **`<lang>/wire--*.json`** stores **strictly pure** ProcessWire `LanguageTranslator` JSON (`{"file": "...", "textdomain": "...", "translations": {"<md5>": {"text": "..."}}}`) encoded with `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES`. Never add metadata keys to target language files.

---

## Translation Guidelines (Mandatory for Humans & AI)

Every translation in this repository — whether written by a human contributor or an AI assistant — **must** follow these rules without exception:

### 1. Always Translate from Base `en/`
- `en/` is the **only canonical source** for all languages, regardless of ProcessWire version.
- Never translate indirectly from another target language (for example, never `tr -> de`).
- Never fabricate textdomains or MD5 hashes; every key must exist in `en/wire--*.json`.

### 2. Human-First Administration Panel Copy
- We are localizing a **CMS administration panel for real humans** (editors, site builders, and administrators), not producing word-for-word machine glosses.
- Keep UI labels, buttons, tabs, table headers, and field descriptions clear, concise, and immediately understandable in an admin interface.
- Maintain consistent terminology across all 215 textdomains for core ProcessWire concepts (Page, Template, Field, Parent, Children, Repeater, Trash, Unpublished, Hidden, Role, Permission, Module, Selector).

### 3. Target-Language Natural Grammar & Chronological Flow
- Structure every phrase according to the **natural grammatical order, word flow, inflection, and idiomatic register of the target language** (for example, natural SOV order and polite imperative/infinitive button labels in Turkish).
- When target-language word order requires swapping placeholder positions, use standard PHP positional placeholders (`%1$s`, `%2$d`, `%2$s ... %1$d`) rather than forcing awkward English syntax.

### 4. No Parenthetical English Source Echoes
- **Never** append the original English term in parentheses next to the translated term.
  - ❌ `Parent` → `Üst sayfa (Parent)`
  - ✅ `Parent` → `Üst Sayfa`
  - ❌ `Global` → `Genel (Global)`
  - ✅ `Global` → `Genel`
  - ❌ `Autojoin` → `Otomatik Yükle (Autojoin)`
  - ✅ `Autojoin` → `Otomatik Yükle`
  - ❌ `textdomain` → `metin alanı (textdomain)`
  - ✅ `textdomain` → `metin alanı`
- **Only exception:** Preserve parentheticals that **already exist in the English source itself** (such as `(AJAX)`, `(LIKE)`, `(UTC)`, `(optional)`).
- Keep genuine proper nouns, product/module names, protocols, file paths, SQL/code keywords, and PHP variables untranslated (`ProcessWire`, `PHP`, `MySQL`, `JSON`, `CSV`, `URL`, `HTTP`, `API`, `$config->httpHosts`, `/site/config.php`, `FieldtypeOptions`, `LIKE`, `UTF-8`, `TinyMCE`, `CKEditor`).

### 5. Canonical ProcessWire Terminology & Glossary (`glossary.json`)
To guarantee long-term sustainability and **zero terminology drift** across all 215 textdomains and every target language, all ProcessWire terms are governed by [`glossary.json`](glossary.json) and enforced automatically by `validate` and `apply`:

- **Keep Class, Module, API & Code Identifiers Untranslated (`do_not_translate`):** Never translate ProcessWire class/module/API identifiers, third-party tools, PHP variables, or paths (`ProcessWire`, `WireArray`, `PageArray`, `Pagefile`, `Pagefiles`, `Pageimage`, `Pageimages`, `PageListSelect`, `FileCompiler`, `FileValidator`, `MarkupHTMLPurifier`, `AdminThemeUikit`, `AdminThemeReno`, `FieldtypeOptions`, `FieldtypePageTable`, `InputfieldTinyMCE`, `InputfieldCKEditor`, `LanguageSupport`, `ProcessLogin`, `ProcessPageList`, `SessionHandlerDB`, `LazyCron`, `JqueryUI`, `ProFields`, `ListerPro`, `TinyMCE`, `CKEditor`, `Akismet`, `SmartyPants`, `Markdown`, `$config`, `/site/config.php`).
- **Translate ProcessWire Domain Concepts by Meaning & Lock One Canonical Equivalent per Language:** Localize ProcessWire UI, schema, and runtime concepts (`Page`, `Parent`, `Child/Children`, `Template`, `Field`, `Fieldtype`, `Inputfield`, `Text formatter`, `Repeater`, `Process`, `Runtime`, `Selector`, `Hook`, `Autojoin`, `Global`, `Autoload`, `Lazy load`, `Toggle`, `Trash`, `Namespace`, `Textdomain`, `Locale`, `Markup`, `Output formatting`, `Sanitizer`, `URL segment`, `Superuser`, `Guest`, etc.) based on their **ProcessWire meaning** — never literal dictionary traps (e.g., never translate `Child` as a human child or `Lazy load` as "Tembel Yükleme") — and use the **single locked canonical term** defined in [`glossary.json`](glossary.json) everywhere.
- **New Language Onboarding:** Before translating any new language (`de`, `fr`, `es`, `ru`, ...), define its locked `translations.<lang>` and `exact_matches` entries in `glossary.json` first. Run `php bin/pw-translate glossary <lang>` to inspect the active table; `missing <lang> --format=json` automatically attaches `glossary_matches` to every untranslated phrase.

| ProcessWire Term | ProcessWire Meaning | Locked `tr` Canonical |
| :--- | :--- | :--- |
| `Page` / `Pages` | Core content node in the hierarchical page tree | `Sayfa` / `Sayfalar` |
| `Parent` | Immediate container page above a page (or parent comment) | `Üst Sayfa` (`Üst Yorum` in comments) |
| `Child` / `Children` | Sub-page(s) directly nested beneath a parent page | `Alt Sayfa` / `Alt Sayfalar` |
| `Template` / `Templates` | Content type defining a fieldgroup, access rules, and optional view file | `Şablon` / `Şablonlar` |
| `Field` / `Fields` | Reusable typed data column attached to templates | `Alan` / `Alanlar` |
| `Fieldtype` | Storage module defining how field data is stored and loaded | `Alan Türü` / `Alan Türleri` |
| `Inputfield` | Admin UI form control module for editing a field | `Girdi Alanı` / `Girdi Alanları` |
| `Text formatter` | Module transforming text values when output formatting is active | `Metin Biçimlendirici` / `Metin Biçimlendiriciler` |
| `Repeater` | Repeatable group of fields stored as internal child items | `Yinelenen Alan` / `Yinelenen Alanlar` |
| `Process` | Admin controller module executing a backend screen (`Process*`) | `İşlem` |
| `Runtime` | Live request execution phase | `Çalışma Zamanı` |
| `Selector` | Query expression string (`template=article, limit=10`) | `Seçici` / `Seçiciler` |
| `Hook` / `Hooks` | Event callback attached to a hookable ProcessWire method | `Kanca` / `Kancalar` |
| `Autojoin` | Field flag preloading field values automatically with the page | `Otomatik Yükle` (`otomatik yükleme`) |
| `Autoload` | Module boot flag loading the module automatically on matching requests | `Otomatik Yükleme` |
| `Lazy load` | Deferred loading of images, editors, or assets until needed | `Geç Yükleme` |
| `Toggle` | Yes/No or On/Off switch field or open/close UI switch | `Anahtar` |
| `Trash` | Soft-deletion container for discarded pages | `Çöp Kutusu` (`Çöpe Taşı` for action verb) |
| `Textdomain` | Identifier mapping a PHP file to its JSON translation file | `Metin Alanı` |
| `Namespace` | PHP namespace declaration used by templates/modules | `Ad Alanı` |
| `Output formatting` | Page state applying display formatters vs. raw API values | `Çıktı Biçimlendirmesi` |
| `URL segment` | Extra path segment handled dynamically by a template | `URL Bölümü` / `URL Bölümleri` |
| `Superuser` / `Guest` | Unrestricted admin role / default unauthenticated visitor role | `Süper Kullanıcı` / `Misafir` |

> See [`glossary.json`](glossary.json) or run `php bin/pw-translate glossary <lang>` for all 55 locked ProcessWire terms and forbidden drift guards.

### 6. Placeholder, HTML, Context & Special Config Fidelity
- Preserve all `printf` specifiers (`%s`, `%d`, `%u`, `%f`, `%1$s`, `%%`), HTML tags, leading/trailing whitespace, and punctuation roles (`:`, `...`, `?`, `!`).
- Respect `_x()` `context`, `_n()` `singular`/`plural`, and inline developer `comment` fields stored in `en/wire--*.json`.
- Respect ProcessWire's special configuration strings (configure them for the target locale instead of translating literally):
  - `wire/modules/LanguageSupport/LanguageSupport.module`: PHP locale list (e.g. `tr_TR.UTF-8, tr_TR.utf8, tr_TR, tr-TR`) and default date format (`Y-m-d H:i:s`).
  - `wire/modules/LanguageSupport/LanguageTranslator.php` & `wire/core/Functions/LanguageFunctions.php`: `0-plural` (must remain `0-plural` or `0-singular` per target language grammar).
  - `wire/modules/Inputfield/InputfieldTinyMCE/InputfieldTinyMCE.module.php`: text direction (`ltr` or `rtl`).
  - Bundled editor & datepicker language codes (TinyMCE, CKEditor, jQuery UI Datepicker, jQuery UI Timepicker).

---

## Deterministic Zero-Hallucination AI Translation Workflow

When asked to complete or update a language pack according to this `README.md` (for example: *"Complete missing `tr` translations for the current ProcessWire version following `pw-translations/README.md`"*), execute the following steps **in order**, translating **term by term, line by line, with zero hallucination**:

1. **Refresh the base `en/` catalog** (if `wire/` was updated):
   ```bash
   php bin/pw-translate extract --wire=../wire
   ```
2. **Apply safe deterministic carryovers** (only 100% unanimous exact matches already translated in other files of the same language):
   ```bash
   php bin/pw-translate sync <lang> --carry-over
   ```
3. **Export the exact missing worklist** (use `--file=<textdomain>` or `--limit=50 --offset=0` to work in focused, error-free batches for large languages):
   ```bash
   php bin/pw-translate missing <lang> --format=json
   ```
4. **Translate term-by-term, line-by-line** strictly following the [Translation Guidelines](#translation-guidelines-mandatory-for-humans--ai) above:
   - Inspect every item's `file`, `line`, `source`, `context`, `plural`, `comment`, `glossary_hints`, and `glossary_matches` (automatically populated from `glossary.json`).
   - Always follow locked terms in `glossary.json` (`php bin/pw-translate glossary <lang>`) and keep `do_not_translate` identifiers verbatim.
   - If a short label or technical message is ambiguous, read the exact referenced line in `../<file>` before translating.
   - Never skip items, never invent hashes, and never append parenthetical English echoes.
5. **Apply translations atomically via the validated CLI writer** (rejects unknown hashes, empty strings, placeholder mismatches, and parenthetical English echoes before writing any file):
   ```bash
   php bin/pw-translate apply <lang> --stdin <<'JSON'
   [
     {
       "textdomain": "wire--core--admin-php",
       "hash": "4770143c60d97dbade93239ed205b417",
       "text": "Lütfen /site/config.php dosyasındaki $config->httpHosts ayarını doldurun"
     }
   ]
   JSON
   ```
6. **Review obsolete keys (if any)** and prune only confirmed removed hashes:
   ```bash
   php bin/pw-translate diff <lang>
   php bin/pw-translate sync <lang> --prune
   ```
7. **Mark the language version** once `missing` reaches `0`:
   ```bash
   php bin/pw-translate sync <lang> --mark-version
   ```
8. **Validate and build**:
   ```bash
   php bin/pw-translate validate --sync-check
   php bin/pw-translate build
   ```

---

## CLI Reference

| Command | Description |
| :--- | :--- |
| `php bin/pw-translate extract [--wire=../wire]` | Extract `en/wire--*.json` (hashes, line numbers, context, plural, comments) from `wire/` and refresh `translations.json`. |
| `php bin/pw-translate status [--json]` | Show release version, base ProcessWire version, and per-language coverage & version status. |
| `php bin/pw-translate diff <lang> [--file=<td>] [--json]` | Compare `en/` vs `<lang>/` for missing files/phrases, obsolete entries, and placeholder mismatches. |
| `php bin/pw-translate missing <lang> [--file=<td>] [--limit=N] [--offset=N] [--format=table\|json\|ndjson]` | Export exact untranslated phrase worklist with line numbers, context, comments, and glossary hints. |
| `php bin/pw-translate sync <lang> [--carry-over] [--prune] [--mark-version[=X.Y.Z]] [--dry-run]` | Normalize key order to `en/`, optionally carry over unanimous exact matches, prune obsolete keys, and sync `translations.json`. |
| `php bin/pw-translate apply <lang> <batch.json> \| --stdin [--allow-parenthetical] [--mark-version] [--dry-run]` | Validate and atomically write a batch of term-by-term translations into `<lang>/wire--*.json`. |
| `php bin/pw-translate init <lang> --name="..." --native="..." --locale="..." [--direction=ltr\|rtl]` | Scaffold a new language folder and register it in `translations.json`. |
| `php bin/pw-translate validate [<lang>] [--strict] [--sync-check] [--json]` | Validate JSON syntax, schema, manifest sync, `glossary.json` locks, placeholders, HTML tags, and parenthetical echoes. |
| `php bin/pw-translate glossary [<lang>] [--json]` | Display canonical ProcessWire terminology and `do_not_translate` identifiers from `glossary.json`. |
| `php bin/pw-translate build [<lang>] [--out=dist] [--with-base]` | Build flat ProcessWire-ready `<lang>.zip` archives and `checksums.sha256` into `dist/`. |
| `php bin/pw-translate release-notes` | Generate Markdown release notes and language coverage table from `translations.json`. |

---

## Adding a New Language

```bash
php bin/pw-translate init de \
  --name="German" \
  --native="Deutsch" \
  --locale="de_DE.UTF-8, de_DE.utf8, de_DE, de-DE" \
  --direction=ltr
```

Then follow the [AI Translation Workflow](#deterministic-zero-hallucination-ai-translation-workflow) (chunking with `--limit=100 --offset=0`, or per file with `--file=<textdomain>`) until `php bin/pw-translate status` reports `100.00%` coverage.

---

## Release Process

1. Ensure all target languages you intend to ship are updated and validated:
   ```bash
   php bin/pw-translate validate --sync-check
   php bin/pw-translate build
   ```
2. Update `"release"` in [`translations.json`](translations.json) to the target version (for example, `"3.0.278"`).
3. Commit and push to `main`.
4. GitHub Actions (`.github/workflows/release.yml`) automatically validates the repository, creates Git tag `v<release>`, builds every configured `<lang>.zip` (`tr.zip`, `de.zip`, ...) plus `checksums.sha256`, and publishes a GitHub Release with all downloadable archives.
