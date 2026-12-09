<?php

declare(strict_types=1);

namespace Totoglu\ProcessWireTranslations;

/**
 * Compares the base en/ catalog against target language packs for diffs,
 * missing worklists, safe exact-match carryovers, placeholders, HTML tags,
 * and parenthetical English echoes.
 */
final class PackAnalyzer
{
	/** @var list<string> Standard inline/block HTML tags checked for tag-count parity */
	private const HTML_TAGS = [
		'a', 'b', 'strong', 'i', 'em', 'u', 'code', 'pre',
		'p', 'ul', 'ol', 'li', 'span', 'div', 'small', 'sub', 'sup',
		'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'table', 'tr', 'td', 'th', 'blockquote',
	];

	/** @var list<string> Special config keys that must never be auto-carried across files */
	private const NON_CARRYOVER_SOURCES = [
		'0-plural',
		'ltr',
		'en',
		'C',
	];

	/**
	 * Analyze a target language pack against the base en/ catalog.
	 *
	 * @param array<string, array{file: string, textdomain: string, translations: array<string, array<string, mixed>>}> $basePack
	 * @param array<string, array{file: string, textdomain: string, translations: array<string, array<string, mixed>>}> $langPack
	 * @param array<string, mixed> $glossary
	 * @return array<string, mixed>
	 */
	public function analyzeLanguage(
		array $basePack,
		array $langPack,
		?string $onlyTextdomain = null,
		array $glossary = [],
		string $lang = ''
	): array {
		$glossaryIndex = $this->buildGlossaryIndex($basePack, $langPack);

		$totalFiles = 0;
		$presentFiles = 0;
		$missingFiles = [];
		$obsoleteFiles = [];
		$totalPhrases = 0;
		$translatedPhrases = 0;
		$missingPhrases = 0;
		$obsoletePhrases = 0;
		$missingItems = [];
		$obsoleteItems = [];
		$placeholderMismatches = [];

		foreach ($basePack as $textdomain => $baseFile) {
			if ($onlyTextdomain !== null && $onlyTextdomain !== '' && $textdomain !== $onlyTextdomain) {
				continue;
			}

			$totalFiles++;
			$langFile = $langPack[$textdomain] ?? null;
			$langTranslations = is_array($langFile) ? $langFile['translations'] : [];

			if ($langFile !== null) {
				$presentFiles++;
			} else {
				$missingFiles[] = $textdomain;
			}

			foreach ($baseFile['translations'] as $hash => $entry) {
				$totalPhrases++;
				$sourceText = (string) ($entry['text'] ?? '');
				$context = (string) ($entry['context'] ?? '');
				$translatedText = isset($langTranslations[$hash]['text']) && is_string($langTranslations[$hash]['text'])
					? $langTranslations[$hash]['text']
					: '';

				if ($translatedText === '') {
					$missingPhrases++;
					$key = $this->glossaryKey($sourceText, $context);
					$hints = isset($glossaryIndex[$key]) ? array_values(array_keys($glossaryIndex[$key])) : [];
					sort($hints);

					$item = [
						'textdomain' => $textdomain,
						'file' => $baseFile['file'],
						'hash' => (string) $hash,
						'line' => (int) ($entry['line'] ?? 0),
						'lines' => isset($entry['lines']) && is_array($entry['lines']) ? $entry['lines'] : [(int) ($entry['line'] ?? 0)],
						'source' => $sourceText,
						'context' => $context,
						'plural' => (string) ($entry['plural'] ?? ''),
						'comment' => (string) ($entry['comment'] ?? ''),
						'glossary_hints' => $hints,
					];

					if ($glossary !== []) {
						$item['glossary_matches'] = $this->matchGlossaryForSource($sourceText, $lang, $glossary);
					}

					$missingItems[] = $item;
					continue;
				}

				$translatedPhrases++;

				$srcPlaceholders = $this->extractPlaceholders($sourceText);
				$dstPlaceholders = $this->extractPlaceholders($translatedText);
				if ($srcPlaceholders !== $dstPlaceholders) {
					$placeholderMismatches[] = [
						'textdomain' => $textdomain,
						'file' => $baseFile['file'],
						'hash' => (string) $hash,
						'source' => $sourceText,
						'translation' => $translatedText,
						'expected' => $srcPlaceholders,
						'actual' => $dstPlaceholders,
					];
				}
			}

			foreach ($langTranslations as $hash => $langEntry) {
				if (!isset($baseFile['translations'][$hash])) {
					$obsoletePhrases++;
					$obsoleteItems[] = [
						'textdomain' => $textdomain,
						'file' => $baseFile['file'],
						'hash' => (string) $hash,
						'text' => (string) ($langEntry['text'] ?? ''),
					];
				}
			}
		}

		foreach ($langPack as $textdomain => $langFile) {
			if ($onlyTextdomain !== null && $onlyTextdomain !== '' && $textdomain !== $onlyTextdomain) {
				continue;
			}
			if (!isset($basePack[$textdomain])) {
				$obsoleteFiles[] = $textdomain;
				foreach ($langFile['translations'] as $hash => $langEntry) {
					$obsoletePhrases++;
					$obsoleteItems[] = [
						'textdomain' => $textdomain,
						'file' => $langFile['file'],
						'hash' => (string) $hash,
						'text' => (string) ($langEntry['text'] ?? ''),
					];
				}
			}
		}

		$coverage = 100.0;
		if ($totalPhrases > 0) {
			$coverage = $missingPhrases === 0
				? 100.0
				: round(($translatedPhrases / $totalPhrases) * 100, 2);
			if ($missingPhrases > 0 && $coverage >= 100.0) {
				$coverage = 99.99;
			}
		}

		return [
			'total_files' => $totalFiles,
			'present_files' => $presentFiles,
			'missing_files' => $missingFiles,
			'obsolete_files' => $obsoleteFiles,
			'total_phrases' => $totalPhrases,
			'translated_phrases' => $translatedPhrases,
			'missing_phrases' => $missingPhrases,
			'obsolete_phrases' => $obsoletePhrases,
			'coverage' => $coverage,
			'missing_items' => $missingItems,
			'obsolete_items' => $obsoleteItems,
			'placeholder_mismatches' => $placeholderMismatches,
		];
	}

	/**
	 * Compute deterministic, unambiguous carryover translations for missing hashes
	 * where the exact same (source, context) already has a single unanimous translation
	 * in other files of the same target language.
	 *
	 * @param array<string, array{file: string, textdomain: string, translations: array<string, array<string, mixed>>}> $basePack
	 * @param array<string, array{file: string, textdomain: string, translations: array<string, array<string, mixed>>}> $langPack
	 * @return list<array{textdomain: string, file: string, hash: string, source: string, text: string}>
	 */
	public function computeSafeCarryOver(array $basePack, array $langPack): array
	{
		$glossaryIndex = $this->buildGlossaryIndex($basePack, $langPack);
		$candidates = [];

		foreach ($basePack as $textdomain => $baseFile) {
			$langTranslations = $langPack[$textdomain]['translations'] ?? [];
			foreach ($baseFile['translations'] as $hash => $entry) {
				$existing = isset($langTranslations[$hash]['text']) && is_string($langTranslations[$hash]['text'])
					? $langTranslations[$hash]['text']
					: '';
				if ($existing !== '') {
					continue;
				}

				$sourceText = (string) ($entry['text'] ?? '');
				$context = (string) ($entry['context'] ?? '');

				if (in_array($sourceText, self::NON_CARRYOVER_SOURCES, true)) {
					continue;
				}

				$key = $this->glossaryKey($sourceText, $context);
				if (!isset($glossaryIndex[$key]) || count($glossaryIndex[$key]) !== 1) {
					continue;
				}

				$unanimous = (string) array_key_first($glossaryIndex[$key]);
				if ($unanimous === '') {
					continue;
				}

				if ($this->extractPlaceholders($sourceText) !== $this->extractPlaceholders($unanimous)) {
					continue;
				}

				$candidates[] = [
					'textdomain' => $textdomain,
					'file' => $baseFile['file'],
					'hash' => (string) $hash,
					'source' => $sourceText,
					'text' => $unanimous,
				];
			}
		}

		return $candidates;
	}

	/**
	 * Extract normalized printf placeholders indexed by 1-based argument slot.
	 *
	 * Handles both sequential (%s, %d) and positional reordering (%2$s ... %1$d)
	 * so target languages with different word orders validate accurately.
	 *
	 * @return array<int, string>
	 */
	public function extractPlaceholders(string $text): array
	{
		$cleaned = str_replace('%%', '', $text);
		if (!str_contains($cleaned, '%')) {
			return [];
		}

		// Skip strftime()-style date/time format strings (e.g. "%b %e, %Y %l:%M %p").
		if (preg_match('/%[YymBAbjHlIMpS]/', $cleaned) === 1) {
			return [];
		}

		if (preg_match_all('/%(?:(\d+)\$)?[+-]?(?:0|\'.)?-?\d*(?:\.\d+)?([bcdeEfFgGhHosuxX])/', $cleaned, $matches, PREG_SET_ORDER) === 0) {
			return [];
		}

		$slots = [];
		$sequentialIndex = 1;

		foreach ($matches as $m) {
			$posStr = $m[1];
			$specifier = $m[2];
			if ($posStr !== '') {
				$slot = (int) $posStr;
			} else {
				$slot = $sequentialIndex;
				$sequentialIndex++;
			}
			$slots[$slot] = $specifier;
		}

		ksort($slots);
		return $slots;
	}

	/**
	 * Count standard HTML opening and closing tags in a string.
	 *
	 * @return array<string, int>
	 */
	public function extractHtmlTags(string $text): array
	{
		if (!str_contains($text, '<')) {
			return [];
		}

		$tagPattern = implode('|', self::HTML_TAGS);
		if (preg_match_all('/<(\/?)(' . $tagPattern . ')(?:\s[^>]*)?>/i', $text, $matches, PREG_SET_ORDER) === 0) {
			return [];
		}

		$counts = [];
		foreach ($matches as $m) {
			$key = ($m[1] === '/' ? '/' : '') . strtolower($m[2]);
			$counts[$key] = ($counts[$key] ?? 0) + 1;
		}

		ksort($counts);
		return $counts;
	}

	/**
	 * Detect forbidden parenthetical English source echoes such as "Üst sayfa (Parent)"
	 * where the parenthetical term does not exist in parentheses in the English source
	 * but matches a word or phrase from the English source.
	 */
	public function detectParentheticalEnglishEcho(string $source, string $translation): ?string
	{
		if (!str_contains($translation, '(')) {
			return null;
		}

		if (preg_match_all('/\(([A-Za-z][A-Za-z0-9 _-]{2,})\)/', $translation, $matches) === 0) {
			return null;
		}

		foreach ($matches[1] as $term) {
			$trimmed = trim($term);
			if ($trimmed === '') {
				continue;
			}

			// Allow if the English source itself contains "(Term)".
			if (stripos($source, '(' . $trimmed . ')') !== false) {
				continue;
			}

			// Flag if the parenthetical English term appears as a word/phrase in the English source.
			$quoted = preg_quote($trimmed, '/');
			if (preg_match('/(?<![A-Za-z0-9])' . $quoted . '(?![A-Za-z0-9])/i', $source) === 1) {
				return $trimmed;
			}
		}

		return null;
	}

	/**
	 * Match canonical glossary terms and do-not-translate identifiers appearing in an English source string.
	 *
	 * @param array<string, mixed> $glossary
	 * @return array{do_not_translate: list<string>, terms: list<array{id: string, en: string, meaning: string, target: array<string, mixed>|null}>}
	 */
	public function matchGlossaryForSource(string $source, string $lang, array $glossary): array
	{
		$sourceNoUrls = preg_replace('#https?://\S+#', ' ', $source) ?? $source;
		$doNotTranslate = [];

		$dntList = isset($glossary['do_not_translate']) && is_array($glossary['do_not_translate'])
			? $glossary['do_not_translate']
			: [];

		foreach ($dntList as $token) {
			if (!is_string($token) || $token === '') {
				continue;
			}
			$quoted = preg_quote($token, '/');
			if (preg_match('/(?<![A-Za-z0-9_])' . $quoted . '(?![A-Za-z0-9_])/', $sourceNoUrls) === 1) {
				$doNotTranslate[] = $token;
			}
		}

		$matchedTerms = [];
		$termsList = isset($glossary['terms']) && is_array($glossary['terms']) ? $glossary['terms'] : [];

		foreach ($termsList as $term) {
			if (!is_array($term) || !isset($term['forms']) || !is_array($term['forms'])) {
				continue;
			}
			$hit = false;
			foreach ($term['forms'] as $form) {
				if (!is_string($form) || $form === '') {
					continue;
				}
				$quoted = preg_quote($form, '/');
				if (preg_match('/(?<![A-Za-z0-9_])' . $quoted . '(?![A-Za-z0-9_])/i', $sourceNoUrls) === 1) {
					$hit = true;
					break;
				}
			}
			if (!$hit) {
				continue;
			}

			$target = null;
			if ($lang !== '' && isset($term['translations'][$lang]) && is_array($term['translations'][$lang])) {
				$target = $term['translations'][$lang];
			}

			$matchedTerms[] = [
				'id' => (string) ($term['id'] ?? ''),
				'en' => (string) ($term['en'] ?? ''),
				'meaning' => (string) ($term['meaning'] ?? ''),
				'target' => $target,
			];
		}

		return [
			'do_not_translate' => $doNotTranslate,
			'terms' => $matchedTerms,
		];
	}

	/**
	 * Build a glossary map of (source + context) => [translatedText => count].
	 *
	 * @param array<string, array{file: string, textdomain: string, translations: array<string, array<string, mixed>>}> $basePack
	 * @param array<string, array{file: string, textdomain: string, translations: array<string, array<string, mixed>>}> $langPack
	 * @return array<string, array<string, int>>
	 */
	private function buildGlossaryIndex(array $basePack, array $langPack): array
	{
		$index = [];

		foreach ($basePack as $textdomain => $baseFile) {
			$langTranslations = $langPack[$textdomain]['translations'] ?? [];
			foreach ($baseFile['translations'] as $hash => $entry) {
				$translated = isset($langTranslations[$hash]['text']) && is_string($langTranslations[$hash]['text'])
					? $langTranslations[$hash]['text']
					: '';
				if ($translated === '') {
					continue;
				}
				$source = (string) ($entry['text'] ?? '');
				$context = (string) ($entry['context'] ?? '');
				$key = $this->glossaryKey($source, $context);
				$index[$key][$translated] = ($index[$key][$translated] ?? 0) + 1;
			}
		}

		return $index;
	}

	private function glossaryKey(string $source, string $context): string
	{
		return $source . "\0" . $context;
	}
}
