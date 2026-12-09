<?php

declare(strict_types=1);

namespace Totoglu\ProcessWireTranslations;

/**
 * Validates translations.json, base en/ catalog, target <lang>/ JSON packs,
 * and incoming term-by-term translation batches.
 */
final class PackValidator
{
	private const VERSION_REGEX = '/^\d+\.\d+\.\d+(?:-[A-Za-z0-9.]+)?$/';

	public function __construct(
		private readonly PackAnalyzer $analyzer
	) {
	}

	/**
	 * Validate translations.json schema, version declarations, and optional disk sync alignment.
	 *
	 * @param array<string, mixed> $manifest
	 * @param array<string, array{file: string, textdomain: string, translations: array<string, array<string, mixed>>}> $basePack
	 * @param array<string, array<string, array{file: string, textdomain: string, translations: array<string, array<string, mixed>>}>> $langPacks
	 * @return array{errors: list<string>, warnings: list<string>}
	 */
	public function validateManifest(array $manifest, array $basePack, array $langPacks, bool $syncCheck): array
	{
		$errors = [];
		$warnings = [];

		$release = $manifest['release'] ?? null;
		if (!is_string($release) || preg_match(self::VERSION_REGEX, $release) !== 1) {
			$errors[] = 'translations.json: "release" must be a valid version string (e.g. "3.0.278").';
		}

		$base = $manifest['base'] ?? null;
		if (!is_array($base)) {
			$errors[] = 'translations.json: missing "base" object.';
		} else {
			if (($base['language'] ?? null) !== 'en') {
				$errors[] = 'translations.json: "base.language" must be "en".';
			}
			$baseVersion = $base['processwire_version'] ?? null;
			if (!is_string($baseVersion) || preg_match(self::VERSION_REGEX, $baseVersion) !== 1) {
				$errors[] = 'translations.json: "base.processwire_version" must be a valid version string.';
			}

			if ($syncCheck) {
				$actualBaseFiles = count($basePack);
				$actualBasePhrases = 0;
				foreach ($basePack as $f) {
					$actualBasePhrases += count($f['translations']);
				}
				if ((int) ($base['files'] ?? -1) !== $actualBaseFiles) {
					$errors[] = "translations.json: base.files ({$base['files']}) does not match en/ on disk ({$actualBaseFiles}).";
				}
				if ((int) ($base['phrases'] ?? -1) !== $actualBasePhrases) {
					$errors[] = "translations.json: base.phrases ({$base['phrases']}) does not match en/ on disk ({$actualBasePhrases}).";
				}
			}
		}

		$languages = $manifest['languages'] ?? null;
		if (!is_array($languages)) {
			$errors[] = 'translations.json: missing "languages" object.';
			return ['errors' => $errors, 'warnings' => $warnings];
		}

		foreach ($languages as $code => $meta) {
			if (!is_string($code) || preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]+)?$/', $code) !== 1) {
				$errors[] = "translations.json: invalid language code \"{$code}\".";
				continue;
			}
			if ($code === 'en') {
				$errors[] = 'translations.json: "en" is reserved for the base catalog and must not appear under "languages".';
				continue;
			}
			if (!is_array($meta)) {
				$errors[] = "translations.json: language \"{$code}\" entry must be an object.";
				continue;
			}

			foreach (['name', 'native_name', 'locale'] as $requiredField) {
				if (!isset($meta[$requiredField]) || !is_string($meta[$requiredField]) || trim($meta[$requiredField]) === '') {
					$errors[] = "translations.json: languages.{$code}.{$requiredField} is required.";
				}
			}

			$direction = $meta['direction'] ?? null;
			if ($direction !== 'ltr' && $direction !== 'rtl') {
				$errors[] = "translations.json: languages.{$code}.direction must be \"ltr\" or \"rtl\".";
			}

			foreach (['processwire_version', 'pack_version'] as $verField) {
				$val = $meta[$verField] ?? null;
				if (!is_string($val) || preg_match(self::VERSION_REGEX, $val) !== 1) {
					$errors[] = "translations.json: languages.{$code}.{$verField} must be a valid version string.";
				}
			}

			if ($syncCheck) {
				$langPack = $langPacks[$code] ?? [];
				$analysis = $this->analyzer->analyzeLanguage($basePack, $langPack);
				$expectedStats = [
					'files' => count($langPack),
					'translated' => $analysis['translated_phrases'],
					'total' => $analysis['total_phrases'],
					'missing' => $analysis['missing_phrases'],
					'obsolete' => $analysis['obsolete_phrases'],
					'coverage' => $analysis['coverage'],
				];

				foreach ($expectedStats as $statKey => $expectedValue) {
					$actualValue = $meta[$statKey] ?? null;
					if ((string) $actualValue !== (string) $expectedValue) {
						$errors[] = "translations.json: languages.{$code}.{$statKey} is out of sync (manifest={$actualValue}, disk={$expectedValue}). Run `php bin/pw-translate sync {$code}`.";
					}
				}
			}
		}

		return ['errors' => $errors, 'warnings' => $warnings];
	}

	/**
	 * Validate the base en/ catalog schema.
	 *
	 * @param array<string, array{file: string, textdomain: string, translations: array<string, array<string, mixed>>}> $basePack
	 * @return array{errors: list<string>, warnings: list<string>}
	 */
	public function validateBasePack(array $basePack): array
	{
		$errors = [];
		$warnings = [];

		if ($basePack === []) {
			$errors[] = 'en/: base catalog is empty. Run `php bin/pw-translate extract --wire=../wire`.';
			return ['errors' => $errors, 'warnings' => $warnings];
		}

		foreach ($basePack as $filenameTd => $data) {
			if ($data['file'] === '' || !str_starts_with($data['file'], 'wire/')) {
				$errors[] = "en/{$filenameTd}.json: invalid or missing \"file\" path.";
			}
			if ($data['textdomain'] !== $filenameTd) {
				$errors[] = "en/{$filenameTd}.json: \"textdomain\" ({$data['textdomain']}) does not match filename.";
			}
			foreach ($data['translations'] as $hash => $entry) {
				if (!is_string($hash) || preg_match('/^[a-f0-9]{32}$/', $hash) !== 1) {
					$errors[] = "en/{$filenameTd}.json: invalid MD5 hash key \"{$hash}\".";
				}
				if (!is_array($entry) || !isset($entry['text']) || !is_string($entry['text']) || $entry['text'] === '') {
					$errors[] = "en/{$filenameTd}.json [{$hash}]: missing non-empty \"text\".";
				}
				if (!isset($entry['line']) || !is_int($entry['line']) || $entry['line'] < 1) {
					$errors[] = "en/{$filenameTd}.json [{$hash}]: missing valid positive integer \"line\".";
				}
			}
		}

		return ['errors' => $errors, 'warnings' => $warnings];
	}

	/**
	 * Validate glossary.json structure.
	 *
	 * @param array<string, mixed> $glossary
	 * @return array{errors: list<string>, warnings: list<string>}
	 */
	public function validateGlossary(array $glossary): array
	{
		$errors = [];
		$warnings = [];

		$dnt = $glossary['do_not_translate'] ?? null;
		if (!is_array($dnt)) {
			$errors[] = 'glossary.json: "do_not_translate" must be an array of strings.';
		} else {
			foreach ($dnt as $idx => $token) {
				if (!is_string($token) || trim($token) === '') {
					$errors[] = "glossary.json: do_not_translate[{$idx}] must be a non-empty string.";
				}
			}
		}

		$terms = $glossary['terms'] ?? null;
		if (!is_array($terms)) {
			$errors[] = 'glossary.json: "terms" must be an array.';
			return ['errors' => $errors, 'warnings' => $warnings];
		}

		$seenIds = [];
		foreach ($terms as $idx => $term) {
			if (!is_array($term)) {
				$errors[] = "glossary.json: terms[{$idx}] must be an object.";
				continue;
			}
			$id = isset($term['id']) && is_string($term['id']) ? trim($term['id']) : '';
			if ($id === '') {
				$errors[] = "glossary.json: terms[{$idx}].id is required.";
			} elseif (isset($seenIds[$id])) {
				$errors[] = "glossary.json: duplicate term id \"{$id}\".";
			} else {
				$seenIds[$id] = true;
			}

			foreach (['en', 'category', 'meaning'] as $req) {
				if (!isset($term[$req]) || !is_string($term[$req]) || trim($term[$req]) === '') {
					$errors[] = "glossary.json: terms[{$idx}] ({$id}) missing required \"{$req}\".";
				}
			}
			if (!isset($term['forms']) || !is_array($term['forms']) || $term['forms'] === []) {
				$errors[] = "glossary.json: terms[{$idx}] ({$id}) must define a non-empty \"forms\" array.";
			}
			if (!isset($term['translations']) || !is_array($term['translations'])) {
				$errors[] = "glossary.json: terms[{$idx}] ({$id}) must define a \"translations\" object.";
			}
		}

		return ['errors' => $errors, 'warnings' => $warnings];
	}

	/**
	 * Validate a target language pack against the base en/ catalog and optional glossary.
	 *
	 * @param array<string, array{file: string, textdomain: string, translations: array<string, array<string, mixed>>}> $basePack
	 * @param array<string, array{file: string, textdomain: string, translations: array<string, array<string, mixed>>}> $langPack
	 * @param array<string, mixed> $glossary
	 * @return array{errors: list<string>, warnings: list<string>}
	 */
	public function validateLanguagePack(
		string $lang,
		array $basePack,
		array $langPack,
		bool $strict,
		array $glossary = []
	): array {
		$errors = [];
		$warnings = [];

		foreach ($langPack as $filenameTd => $data) {
			if ($data['file'] === '' || !str_starts_with($data['file'], 'wire/')) {
				$errors[] = "{$lang}/{$filenameTd}.json: invalid or missing \"file\" path.";
			}
			if ($data['textdomain'] !== $filenameTd) {
				$errors[] = "{$lang}/{$filenameTd}.json: \"textdomain\" ({$data['textdomain']}) does not match filename.";
			}

			$baseFile = $basePack[$filenameTd] ?? null;
			if ($baseFile === null) {
				$msg = "{$lang}/{$filenameTd}.json: textdomain does not exist in base en/ catalog (obsolete file).";
				if ($strict) {
					$errors[] = $msg;
				} else {
					$warnings[] = $msg;
				}
				continue;
			}

			foreach ($data['translations'] as $hash => $entry) {
				if (!is_string($hash) || preg_match('/^[a-f0-9]{32}$/', $hash) !== 1) {
					$errors[] = "{$lang}/{$filenameTd}.json: invalid MD5 hash key \"{$hash}\".";
					continue;
				}
				if (!is_array($entry)) {
					$errors[] = "{$lang}/{$filenameTd}.json [{$hash}]: entry must be an object.";
					continue;
				}

				$extraKeys = array_diff(array_keys($entry), ['text']);
				if ($extraKeys !== []) {
					$errors[] = "{$lang}/{$filenameTd}.json [{$hash}]: target pack entries must only contain \"text\" (found: " . implode(', ', $extraKeys) . ').';
				}

				$text = isset($entry['text']) && is_string($entry['text']) ? $entry['text'] : '';
				if ($text === '') {
					$errors[] = "{$lang}/{$filenameTd}.json [{$hash}]: empty \"text\" value (omit untranslated entries instead).";
					continue;
				}

				if (!isset($baseFile['translations'][$hash])) {
					$msg = "{$lang}/{$filenameTd}.json [{$hash}]: hash does not exist in base en/ catalog (obsolete).";
					if ($strict) {
						$errors[] = $msg;
					} else {
						$warnings[] = $msg;
					}
					continue;
				}

				$sourceText = (string) ($baseFile['translations'][$hash]['text'] ?? '');

				$srcPlaceholders = $this->analyzer->extractPlaceholders($sourceText);
				$dstPlaceholders = $this->analyzer->extractPlaceholders($text);
				if ($srcPlaceholders !== $dstPlaceholders) {
					$errors[] = sprintf(
						'%s/%s.json [%s]: placeholder mismatch (expected %s, got %s).',
						$lang,
						$filenameTd,
						$hash,
						json_encode($srcPlaceholders),
						json_encode($dstPlaceholders)
					);
				}

				$srcTags = $this->analyzer->extractHtmlTags($sourceText);
				$dstTags = $this->analyzer->extractHtmlTags($text);
				if ($srcTags !== $dstTags) {
					$msg = sprintf(
						'%s/%s.json [%s]: HTML tag mismatch (expected %s, got %s).',
						$lang,
						$filenameTd,
						$hash,
						json_encode($srcTags),
						json_encode($dstTags)
					);
					if ($strict) {
						$errors[] = $msg;
					} else {
						$warnings[] = $msg;
					}
				}

				$echoTerm = $this->analyzer->detectParentheticalEnglishEcho($sourceText, $text);
				if ($echoTerm !== null) {
					$msg = "{$lang}/{$filenameTd}.json [{$hash}]: parenthetical English source echo \"({$echoTerm})\" in \"{$text}\".";
					if ($strict) {
						$errors[] = $msg;
					} else {
						$warnings[] = $msg;
					}
				}

				if ($glossary !== []) {
					$gRes = $this->validateGlossaryRulesForPhrase($lang, $filenameTd, (string) $hash, $sourceText, $text, $glossary, $strict);
					foreach ($gRes['errors'] as $err) {
						$errors[] = $err;
					}
					foreach ($gRes['warnings'] as $warn) {
						$warnings[] = $warn;
					}
				}
			}
		}

		return ['errors' => $errors, 'warnings' => $warnings];
	}

	/**
	 * Validate a single translation item before writing it via `apply`.
	 *
	 * @param array<string, array{file: string, textdomain: string, translations: array<string, array<string, mixed>>}> $basePack
	 * @param array<string, mixed> $glossary
	 * @return list<string>
	 */
	public function validateBatchItem(
		string $textdomain,
		string $hash,
		string $translatedText,
		array $basePack,
		bool $allowParenthetical = false,
		array $glossary = [],
		string $lang = ''
	): array {
		$errors = [];

		if (!isset($basePack[$textdomain])) {
			return ["Unknown textdomain \"{$textdomain}\" (not in en/ base catalog)."];
		}

		if (!isset($basePack[$textdomain]['translations'][$hash])) {
			return ["Unknown hash \"{$hash}\" in textdomain \"{$textdomain}\" (not in en/ base catalog)."];
		}

		if (trim($translatedText) === '') {
			return ["Empty translation for {$textdomain} [{$hash}]."];
		}

		$sourceText = (string) ($basePack[$textdomain]['translations'][$hash]['text'] ?? '');

		$srcPlaceholders = $this->analyzer->extractPlaceholders($sourceText);
		$dstPlaceholders = $this->analyzer->extractPlaceholders($translatedText);
		if ($srcPlaceholders !== $dstPlaceholders) {
			$errors[] = sprintf(
				'Placeholder mismatch for %s [%s]: expected %s, got %s.',
				$textdomain,
				$hash,
				json_encode($srcPlaceholders),
				json_encode($dstPlaceholders)
			);
		}

		if (!$allowParenthetical) {
			$echoTerm = $this->analyzer->detectParentheticalEnglishEcho($sourceText, $translatedText);
			if ($echoTerm !== null) {
				$errors[] = "Parenthetical English source echo \"({$echoTerm})\" is forbidden in {$textdomain} [{$hash}]: \"{$translatedText}\".";
			}
		}

		if ($glossary !== [] && $lang !== '') {
			$gRes = $this->validateGlossaryRulesForPhrase($lang, $textdomain, $hash, $sourceText, $translatedText, $glossary, false);
			foreach ($gRes['errors'] as $err) {
				$errors[] = $err;
			}
		}

		return $errors;
	}

	/**
	 * Enforce glossary exact-match locks, forbidden drift patterns, and do-not-translate identifiers.
	 *
	 * @param array<string, mixed> $glossary
	 * @return array{errors: list<string>, warnings: list<string>}
	 */
	private function validateGlossaryRulesForPhrase(
		string $lang,
		string $textdomain,
		string $hash,
		string $sourceText,
		string $translatedText,
		array $glossary,
		bool $strict
	): array {
		$errors = [];
		$warnings = [];

		$terms = isset($glossary['terms']) && is_array($glossary['terms']) ? $glossary['terms'] : [];
		foreach ($terms as $term) {
			if (!is_array($term)) {
				continue;
			}

			// 1. Standalone exact-match canonical lock.
			if (isset($term['exact_matches'][$sourceText][$lang]) && is_string($term['exact_matches'][$sourceText][$lang])) {
				$canonical = $term['exact_matches'][$sourceText][$lang];
				$allowed = [$canonical];
				if (isset($term['allow_by_textdomain'][$sourceText][$textdomain]) && is_array($term['allow_by_textdomain'][$sourceText][$textdomain])) {
					foreach ($term['allow_by_textdomain'][$sourceText][$textdomain] as $alt) {
						if (is_string($alt)) {
							$allowed[] = $alt;
						}
					}
				}
				if (!in_array($translatedText, $allowed, true)) {
					$errors[] = "{$lang}/{$textdomain}.json [{$hash}]: glossary mismatch for \"{$sourceText}\" (expected \"{$canonical}\", got \"{$translatedText}\").";
				}
			}

			// 2. Forbidden drift patterns for this language.
			if (isset($term['forbidden'][$lang]) && is_array($term['forbidden'][$lang])) {
				$canonicalHint = isset($term['translations'][$lang]['singular']) && is_string($term['translations'][$lang]['singular'])
					? $term['translations'][$lang]['singular']
					: (string) ($term['en'] ?? '');
				foreach ($term['forbidden'][$lang] as $bad) {
					if (is_string($bad) && $bad !== '' && str_contains($translatedText, $bad)) {
						$errors[] = "{$lang}/{$textdomain}.json [{$hash}]: forbidden glossary drift \"{$bad}\" in \"{$translatedText}\" (use \"{$canonicalHint}\").";
					}
				}
			}
		}

		// 3. Do-not-translate identifier preservation check (outside URLs).
		$dntList = isset($glossary['do_not_translate']) && is_array($glossary['do_not_translate'])
			? $glossary['do_not_translate']
			: [];
		$sourceNoUrls = preg_replace('#https?://\S+#', ' ', $sourceText) ?? $sourceText;

		foreach ($dntList as $token) {
			if (!is_string($token) || $token === '') {
				continue;
			}
			$quoted = preg_quote($token, '/');
			if (preg_match('/(?<![A-Za-z0-9_])' . $quoted . '(?![A-Za-z0-9_])/', $sourceNoUrls) !== 1) {
				continue;
			}
			if (!str_contains($translatedText, $token)) {
				$msg = "{$lang}/{$textdomain}.json [{$hash}]: non-translatable identifier \"{$token}\" missing from \"{$translatedText}\".";
				if ($strict) {
					$errors[] = $msg;
				} else {
					$warnings[] = $msg;
				}
			}
		}

		return ['errors' => $errors, 'warnings' => $warnings];
	}
}
