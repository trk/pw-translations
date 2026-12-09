## Summary

Briefly describe the language pack updates introduced by this pull request (e.g., language code, target ProcessWire version, or corrected phrases).

## Related Issue

Fixes #

## Checklist

- [ ] All translations were authored directly from the `en/` base catalog
- [ ] Phrasing is natural, concise, human-first admin UI copy following the target language's grammatical flow
- [ ] Canonical ProcessWire terminology in `glossary.json` is followed with zero drift
- [ ] No parenthetical English source echoes (e.g. `Üst sayfa (Parent)`) were introduced
- [ ] All `printf` placeholders (`%s`, `%d`, `%1$s`) and HTML tags are preserved
- [ ] `php bin/pw-translate validate --strict --sync-check` passes with 0 errors
- [ ] `translations.json` stats and version fields are synchronized
