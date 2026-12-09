<?php

declare(strict_types=1);

namespace Totoglu\ProcessWireTranslations;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Standalone ProcessWire core translation extractor.
 *
 * Mirrors ProcessWire's LanguageParser and LanguageTranslator hashing/textdomain
 * rules without requiring a booted ProcessWire runtime or database connection.
 */
final class WireExtractor
{
	/** @var list<string> */
	private const EXTENSIONS = ['php', 'module', 'inc'];

	/** @var list<string> */
	private const EXCLUDED_RELATIVE_FILES = [
		'wire/modules/LanguageSupport/LanguageParser.php',
	];

	/**
	 * Detect the ProcessWire core version from wire/core/ProcessWire.php.
	 */
	public function detectProcessWireVersion(string $wireDir): string
	{
		$wireDir = rtrim($wireDir, '/\\');
		$pwFile = $wireDir . '/core/ProcessWire.php';
		if (!is_file($pwFile)) {
			throw new RuntimeException("ProcessWire bootstrap not found: {$pwFile}");
		}

		$content = file_get_contents($pwFile);
		if ($content === false) {
			throw new RuntimeException("Unable to read ProcessWire bootstrap: {$pwFile}");
		}

		if (
			preg_match('/const\s+versionMajor\s*=\s*(\d+)\s*;/', $content, $major) !== 1 ||
			preg_match('/const\s+versionMinor\s*=\s*(\d+)\s*;/', $content, $minor) !== 1 ||
			preg_match('/const\s+versionRevision\s*=\s*(\d+)\s*;/', $content, $revision) !== 1
		) {
			throw new RuntimeException("Unable to detect ProcessWire version constants in {$pwFile}");
		}

		return $major[1] . '.' . $minor[1] . '.' . $revision[1];
	}

	/**
	 * Convert a relative path (e.g. wire/core/Admin/AdminTheme.php) to a ProcessWire textdomain.
	 */
	public function filenameToTextdomain(string $relativePath): string
	{
		$normalized = str_replace('\\', '/', ltrim($relativePath, '/\\'));
		$textdomain = str_replace('/', '--', $normalized);
		$textdomain = str_replace('.', '-', $textdomain);
		return strtolower($textdomain);
	}

	/**
	 * Compute the exact ProcessWire MD5 translation hash for a phrase and optional context.
	 */
	public function computeHash(string $text, string $context = ''): string
	{
		$combined = $text . $context;
		if (str_contains($combined, '\\n')) {
			$combined = str_replace('\\n', "\n", $combined);
		}
		return md5($combined);
	}

	/**
	 * Recursively discover translatable files inside wire/.
	 *
	 * @return list<string> Sorted relative paths beginning with "wire/"
	 */
	public function findTranslatableFiles(string $wireDir): array
	{
		$realWireDir = realpath($wireDir);
		if ($realWireDir === false || !is_dir($realWireDir)) {
			throw new RuntimeException("wire/ directory does not exist: {$wireDir}");
		}

		$realWireDir = rtrim(str_replace('\\', '/', $realWireDir), '/');
		$files = [];

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($realWireDir, FilesystemIterator::SKIP_DOTS)
		);

		/** @var SplFileInfo $fileInfo */
		foreach ($iterator as $fileInfo) {
			if (!$fileInfo->isFile()) {
				continue;
			}

			$pathname = str_replace('\\', '/', $fileInfo->getPathname());
			$relativeUnderWire = ltrim(substr($pathname, strlen($realWireDir)), '/');

			if ($this->hasHiddenPathSegment($relativeUnderWire)) {
				continue;
			}

			$ext = strtolower($fileInfo->getExtension());
			if (!in_array($ext, self::EXTENSIONS, true)) {
				continue;
			}

			$relativePath = 'wire/' . $relativeUnderWire;
			if (in_array($relativePath, self::EXCLUDED_RELATIVE_FILES, true)) {
				continue;
			}

			$content = file_get_contents($pathname);
			if ($content === false || $content === '') {
				continue;
			}

			if (!$this->containsTranslationCall($content)) {
				continue;
			}

			if ($this->isMarkedNonTranslatable($relativePath, $content)) {
				continue;
			}

			$files[] = $relativePath;
		}

		sort($files);
		return $files;
	}

	/**
	 * Extract all translatable files and phrases from wire/.
	 *
	 * @return array{
	 *     version: string,
	 *     files: array<string, array{
	 *         file: string,
	 *         textdomain: string,
	 *         translations: array<string, array<string, mixed>>
	 *     }>
	 * }
	 */
	public function extractAll(string $wireDir): array
	{
		$realWireDir = realpath($wireDir);
		if ($realWireDir === false || !is_dir($realWireDir)) {
			throw new RuntimeException("wire/ directory does not exist: {$wireDir}");
		}

		$realWireDir = rtrim(str_replace('\\', '/', $realWireDir), '/');
		$version = $this->detectProcessWireVersion($realWireDir);
		$relativeFiles = $this->findTranslatableFiles($realWireDir);
		$extracted = [];

		foreach ($relativeFiles as $relativePath) {
			$subPath = substr($relativePath, strlen('wire/'));
			$absolutePath = $realWireDir . '/' . $subPath;
			$translations = $this->parseFile($absolutePath);
			if ($translations === []) {
				continue;
			}

			$textdomain = $this->filenameToTextdomain($relativePath);
			$extracted[$textdomain] = [
				'file' => $relativePath,
				'textdomain' => $textdomain,
				'translations' => $translations,
			];
		}

		ksort($extracted);

		return [
			'version' => $version,
			'files' => $extracted,
		];
	}

	/**
	 * Parse a single PHP/module/inc file using ProcessWire's LanguageParser rules
	 * while capturing 1-based line numbers, context, plural roles, comments, and alternates.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function parseFile(string $absolutePath): array
	{
		if (!is_file($absolutePath)) {
			return [];
		}

		$data = file_get_contents($absolutePath);
		if ($data === false || $data === '') {
			return [];
		}

		$alternatesByHash = [];
		$data = $this->extractArrayTranslations($data, $alternatesByHash);

		$matchGroups = [
			1 => [],
			2 => [],
			3 => [],
			4 => [],
		];

		// 1. $this->_('text')
		preg_match_all(
			'/(>_)\(\s*' .
			'([\'"])(.+?)(?<!\\\\)\\2' .
			'\s*\)+(.*)$/m',
			$data,
			$matchGroups[1],
			PREG_OFFSET_CAPTURE
		);

		// 2. __('text', textdomain)
		preg_match_all(
			'/([\s.=(\\\\,]__|=>__|^__)\(\s*' .
			'([\'"])(.+?)(?<!\\\\)\\2\s*' .
			'(?:,\s*[^)]+)?\)+(.*)$/m',
			$data,
			$matchGroups[2],
			PREG_OFFSET_CAPTURE
		);

		// 3. _x('text', 'context', textdomain) or $this->_x('text', 'context')
		preg_match_all(
			'/([\s.=>(\\\\,]_x|^_x)\(\s*' .
			'([\'"])(.+?)(?<!\\\\)\\2\s*,\s*' .
			'([\'"])(.+?)(?<!\\\\)\\4\s*' .
			'[^)]*\)+(.*)$/m',
			$data,
			$matchGroups[3],
			PREG_OFFSET_CAPTURE
		);

		// 4. _n('singular', 'plural', $cnt, textdomain) or $this->_n(...)
		preg_match_all(
			'/([\s.=>(\\\\,]_n|^_n)\(\s*' .
			'([\'"])(.+?)(?<!\\\\)\\2\s*,\s*' .
			'([\'"])(.+?)(?<!\\\\)\\4\s*,\s*' .
			'.+?\)+(.*)$/m',
			$data,
			$matchGroups[4],
			PREG_OFFSET_CAPTURE
		);

		$entries = [];

		foreach ($matchGroups as $group) {
			if ($group === [] || !isset($group[3]) || $group[3] === []) {
				continue;
			}

			foreach ($group[3] as $key => $textCapture) {
				$rawText = $textCapture[0];
				$offset = $textCapture[1];
				$line = substr_count($data, "\n", 0, $offset) + 1;

				$match = $this->buildMatch($group, $key, $rawText, $line);
				$this->recordMatch($entries, $match, $alternatesByHash);

				if ($match['plural'] !== '') {
					$pluralMatch = $match;
					$pluralMatch['text'] = $match['plural'];
					$pluralMatch['pluralRole'] = 'plural';
					$this->recordMatch($entries, $pluralMatch, $alternatesByHash);
				}
			}
		}

		// Sort entries by first appearance line number for deterministic, readable catalogs.
		uasort($entries, static function (array $a, array $b): int {
			return ((int) $a['line']) <=> ((int) $b['line']);
		});

		return $entries;
	}

	/**
	 * Pre-parse array translations such as __(['New', 'Old']) identically to LanguageParser.
	 *
	 * @param array<string, array<string, string>> $alternatesByHash
	 */
	private function extractArrayTranslations(string $data, array &$alternatesByHash): string
	{
		if (!str_contains($data, '_([')) {
			return $data;
		}

		$regex =
			'/((?:->_|\b__|\b_n|\b_x)\(\[\s*)' .
			'([\'"])(.+?)(?<!\\\\)\\2' .
			'([^\]]*?\])\s*' .
			'([^)]*\))/m';

		$funcTypes = [
			'->_(' => '>',
			'__(' => '_',
			'_n(' => 'n',
			'_x(' => 'x',
		];

		if (preg_match_all($regex, $data, $m) === 0) {
			return $data;
		}

		foreach ($m[0] as $key => $find) {
			$func = trim(str_replace('[', '', $m[1][$key]));
			$funcType = $funcTypes[$func] ?? '_';
			$quote = $m[2][$key];
			$text1Raw = $m[3][$key];
			$textArrayStr = trim($m[4][$key], ' ,[]');
			$theRest = $m[5][$key];
			$context = '';

			$trimRest = ltrim($theRest, ', ');
			if ($funcType === 'x' && (str_starts_with($trimRest, '"') || str_starts_with($trimRest, "'"))) {
				if (preg_match('/^([\'"])(.+?)(?<!\\\\)\\1/', $trimRest, $ctxMatch) === 1) {
					$context = $ctxMatch[2];
				}
			}

			$replace = $func . $quote . $text1Raw . $quote . $theRest;
			$data = str_replace($find, $replace, $data);
			$text1 = $this->unescapeText($text1Raw);

			if (preg_match_all('/(^|,\s*)([\'"])(.+?)(?<!\\\\)\\2/', $textArrayStr, $altMatches) > 0) {
				$hash1 = $this->computeHash($text1, $context);
				if (!isset($alternatesByHash[$hash1])) {
					$alternatesByHash[$hash1] = [];
				}
				foreach ($altMatches[3] as $altRaw) {
					$altText = $this->unescapeText($altRaw);
					$altHash = $this->computeHash($altRaw, $context);
					$alternatesByHash[$hash1][$altHash] = $altText;
				}
			}
		}

		return $data;
	}

	/**
	 * Build a normalized match array from a preg_match_all capture group.
	 *
	 * @param array<int, array<int, array{0: string, 1: int}>> $group
	 * @return array{text: string, context: string, plural: string, pluralRole: string, tail: string, line: int}
	 */
	private function buildMatch(array $group, int $key, string $rawText, int $line): array
	{
		$match = [
			'text' => $rawText,
			'context' => '',
			'plural' => '',
			'pluralRole' => '',
			'tail' => '',
			'line' => $line,
		];

		$prefix = $group[1][$key][0];
		$funcType = substr($prefix, 0, 1);
		$funcType2 = substr($prefix, -1);
		if ($funcType2 === 'x' || $funcType2 === 'n') {
			$funcType = $funcType2;
		}

		if ($funcType === 'x') {
			$match['tail'] = $group[6][$key][0];
			$match['context'] = $group[5][$key][0];
		} elseif ($funcType === 'n') {
			$match['tail'] = $group[6][$key][0];
			$match['plural'] = $group[5][$key][0];
			$match['pluralRole'] = 'singular';
		} else {
			$match['tail'] = $group[4][$key][0];
		}

		return $match;
	}

	/**
	 * Record a parsed match into the entries map keyed by ProcessWire MD5 hash.
	 *
	 * @param array<string, array<string, mixed>> $entries
	 * @param array{text: string, context: string, plural: string, pluralRole: string, tail: string, line: int} $match
	 * @param array<string, array<string, string>> $alternatesByHash
	 */
	private function recordMatch(array &$entries, array $match, array $alternatesByHash): void
	{
		$text = $this->unescapeText($match['text']);
		$context = $match['context'];
		$hash = $this->computeHash($text, $context);
		$line = $match['line'];

		$comment = '';
		if (str_contains($match['tail'], '//')) {
			if (preg_match('![^:"\']//(.+)$!', $match['tail'], $commentMatch) === 1) {
				$comment = trim($commentMatch[1]);
			}
		}

		if (!isset($entries[$hash])) {
			$entry = [
				'text' => $text,
				'line' => $line,
			];
			if ($context !== '') {
				$entry['context'] = $context;
			}
			if ($match['pluralRole'] !== '') {
				$entry['plural'] = $match['pluralRole'];
			}
			if ($comment !== '') {
				$entry['comment'] = $comment;
			}
			if (isset($alternatesByHash[$hash]) && $alternatesByHash[$hash] !== []) {
				$entry['alternates'] = $alternatesByHash[$hash];
			}
			$entries[$hash] = $entry;
			return;
		}

		$existingLines = isset($entries[$hash]['lines']) && is_array($entries[$hash]['lines'])
			? $entries[$hash]['lines']
			: [$entries[$hash]['line']];

		if (!in_array($line, $existingLines, true)) {
			$existingLines[] = $line;
			sort($existingLines);
			$entries[$hash]['line'] = $existingLines[0];
			if (count($existingLines) > 1) {
				$entries[$hash]['lines'] = $existingLines;
			}
		}

		if ($comment !== '' && (!isset($entries[$hash]['comment']) || $entries[$hash]['comment'] === '')) {
			$entries[$hash]['comment'] = $comment;
		}
	}

	/**
	 * Unescape characters identically to ProcessWire's LanguageParser::unescapeText().
	 */
	private function unescapeText(string $text): string
	{
		if (str_contains($text, '\\')) {
			$text = str_replace(
				['\\"', '\\\'', '\\$', '\\n', '\\'],
				['"', "'", '$', "\n", '\\'],
				$text
			);
		}
		return $text;
	}

	/**
	 * Check if any path segment starts with a hidden/skipped prefix (., -, \).
	 */
	private function hasHiddenPathSegment(string $relativePath): bool
	{
		foreach (explode('/', $relativePath) as $segment) {
			if ($segment === '') {
				continue;
			}
			$first = $segment[0];
			if ($first === '.' || $first === '-' || $first === '\\') {
				return true;
			}
		}
		return false;
	}

	/**
	 * Fast pre-check mirroring ProcessLanguageTranslator::findTranslatableFiles().
	 */
	private function containsTranslationCall(string $content): bool
	{
		foreach (['$this->_(', '$this->_n(', '$this->_x('] as $needle) {
			if (str_contains($content, $needle)) {
				return true;
			}
		}

		foreach (['__(', '_n(', '_x('] as $needle) {
			$offset = 0;
			while (($pos = strpos($content, $needle, $offset)) !== false) {
				$prev = $pos > 0 ? $content[$pos - 1] : ' ';
				if (!ctype_alnum($prev) && $prev !== '_') {
					return true;
				}
				$offset = $pos + strlen($needle);
			}
		}

		return false;
	}

	/**
	 * Respect __(file-not-translatable) only when placed inside PHP comments,
	 * avoiding false exclusions when source code checks for that marker as a string literal.
	 */
	private function isMarkedNonTranslatable(string $relativePath, string $content): bool
	{
		if (!str_contains($content, '__(file-not-translatable)')) {
			return false;
		}

		if ($relativePath === 'wire/modules/LanguageSupport/ProcessLanguageTranslator.module') {
			return false;
		}

		$tokens = token_get_all($content);
		foreach ($tokens as $token) {
			if (!is_array($token)) {
				continue;
			}
			if (($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) && str_contains($token[1], '__(file-not-translatable)')) {
				return true;
			}
		}

		return false;
	}
}
