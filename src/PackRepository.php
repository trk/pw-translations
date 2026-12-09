<?php

declare(strict_types=1);

namespace Totoglu\ProcessWireTranslations;

use JsonException;
use RuntimeException;

/**
 * Reads and writes translations.json, base en/ catalogs, and target <lang>/ ProcessWire JSON packs.
 */
final class PackRepository
{
	public const JSON_FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

	private readonly string $rootDir;

	public function __construct(string $rootDir)
	{
		$this->rootDir = rtrim($rootDir, '/\\');
	}

	public function getRootDir(): string
	{
		return $this->rootDir;
	}

	public function getManifestPath(): string
	{
		return $this->rootDir . '/translations.json';
	}

	public function getGlossaryPath(): string
	{
		return $this->rootDir . '/glossary.json';
	}

	public function getLanguageDir(string $lang): string
	{
		return $this->rootDir . '/' . $lang;
	}

	/**
	 * Read canonical glossary.json if present.
	 *
	 * @return array{version: int, do_not_translate: list<string>, terms: list<array<string, mixed>>}
	 */
	public function readGlossary(): array
	{
		$path = $this->getGlossaryPath();
		if (!is_file($path)) {
			return [
				'version' => 1,
				'do_not_translate' => [],
				'terms' => [],
			];
		}

		$raw = file_get_contents($path);
		if ($raw === false) {
			throw new RuntimeException("Unable to read glossary: {$path}");
		}

		try {
			$decoded = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			throw new RuntimeException("Invalid JSON in glossary.json: {$e->getMessage()}", 0, $e);
		}

		if (!is_array($decoded)) {
			throw new RuntimeException('glossary.json must decode to a JSON object.');
		}

		return [
			'version' => isset($decoded['version']) && is_int($decoded['version']) ? $decoded['version'] : 1,
			'do_not_translate' => isset($decoded['do_not_translate']) && is_array($decoded['do_not_translate']) ? array_values($decoded['do_not_translate']) : [],
			'terms' => isset($decoded['terms']) && is_array($decoded['terms']) ? array_values($decoded['terms']) : [],
		];
	}

	/**
	 * Read translations.json manifest.
	 *
	 * @return array<string, mixed>
	 */
	public function readManifest(): array
	{
		$path = $this->getManifestPath();
		if (!is_file($path)) {
			throw new RuntimeException("Manifest file not found: {$path}");
		}

		$raw = file_get_contents($path);
		if ($raw === false) {
			throw new RuntimeException("Unable to read manifest: {$path}");
		}

		try {
			$decoded = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			throw new RuntimeException("Invalid JSON in translations.json: {$e->getMessage()}", 0, $e);
		}

		if (!is_array($decoded)) {
			throw new RuntimeException('translations.json must decode to a JSON object.');
		}

		return $decoded;
	}

	/**
	 * Write translations.json manifest with deterministic UTF-8 JSON formatting.
	 *
	 * @param array<string, mixed> $manifest
	 */
	public function writeManifest(array $manifest): void
	{
		$json = json_encode($manifest, self::JSON_FLAGS) . "\n";
		if (file_put_contents($this->getManifestPath(), $json, LOCK_EX) === false) {
			throw new RuntimeException('Unable to write translations.json');
		}
	}

	/**
	 * Return sorted list of configured target language codes from translations.json.
	 *
	 * @return list<string>
	 */
	public function listConfiguredLanguages(): array
	{
		$manifest = $this->readManifest();
		$languages = $manifest['languages'] ?? [];
		if (!is_array($languages)) {
			return [];
		}

		$codes = array_keys($languages);
		sort($codes);
		return array_values(array_map('strval', $codes));
	}

	/**
	 * Load all wire--*.json files from a language directory (including "en").
	 *
	 * @return array<string, array{file: string, textdomain: string, translations: array<string, array<string, mixed>>}>
	 */
	public function readPack(string $lang): array
	{
		$dir = $this->getLanguageDir($lang);
		if (!is_dir($dir)) {
			return [];
		}

		$files = glob($dir . '/wire--*.json');
		if ($files === false) {
			return [];
		}

		sort($files);
		$pack = [];

		foreach ($files as $filePath) {
			$raw = file_get_contents($filePath);
			if ($raw === false) {
				throw new RuntimeException("Unable to read translation file: {$filePath}");
			}

			try {
				$data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
			} catch (JsonException $e) {
				throw new RuntimeException("Invalid JSON in {$filePath}: {$e->getMessage()}", 0, $e);
			}

			if (!is_array($data)) {
				throw new RuntimeException("Expected JSON object in {$filePath}");
			}

			$textdomain = basename($filePath, '.json');
			$pack[$textdomain] = [
				'file' => isset($data['file']) && is_string($data['file']) ? $data['file'] : '',
				'textdomain' => isset($data['textdomain']) && is_string($data['textdomain']) ? $data['textdomain'] : '',
				'translations' => isset($data['translations']) && is_array($data['translations']) ? $data['translations'] : [],
			];
		}

		return $pack;
	}

	/**
	 * Write the complete base en/ catalog and remove any stale en/wire--*.json files.
	 *
	 * @param array<string, array{file: string, textdomain: string, translations: array<string, array<string, mixed>>}> $extractedFiles
	 */
	public function writeBasePack(array $extractedFiles): void
	{
		$dir = $this->getLanguageDir('en');
		if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
			throw new RuntimeException("Unable to create base directory: {$dir}");
		}

		$expectedPaths = [];
		foreach ($extractedFiles as $textdomain => $payload) {
			$path = $dir . '/' . $textdomain . '.json';
			$expectedPaths[$path] = true;
			$json = json_encode($payload, self::JSON_FLAGS) . "\n";
			if (file_put_contents($path, $json, LOCK_EX) === false) {
				throw new RuntimeException("Unable to write base file: {$path}");
			}
		}

		$existing = glob($dir . '/wire--*.json');
		if ($existing !== false) {
			foreach ($existing as $existingPath) {
				if (!isset($expectedPaths[$existingPath])) {
					unlink($existingPath);
				}
			}
		}
	}

	/**
	 * Write a single target language textdomain file in pure ProcessWire LanguageTranslator format.
	 *
	 * @param array<string, array{text: string}> $translations
	 */
	public function writeLanguageFile(string $lang, string $file, string $textdomain, array $translations): void
	{
		$dir = $this->getLanguageDir($lang);
		if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
			throw new RuntimeException("Unable to create language directory: {$dir}");
		}

		$path = $dir . '/' . $textdomain . '.json';
		$cleanTranslations = [];

		foreach ($translations as $hash => $entry) {
			$text = isset($entry['text']) && is_string($entry['text']) ? $entry['text'] : '';
			if ($text === '') {
				continue;
			}
			$cleanTranslations[(string) $hash] = ['text' => $text];
		}

		if ($cleanTranslations === []) {
			if (is_file($path)) {
				unlink($path);
			}
			return;
		}

		$payload = [
			'file' => $file,
			'textdomain' => $textdomain,
			'translations' => $cleanTranslations,
		];

		$json = json_encode($payload, self::JSON_FLAGS) . "\n";
		if (file_put_contents($path, $json, LOCK_EX) === false) {
			throw new RuntimeException("Unable to write language file: {$path}");
		}
	}

	/**
	 * Delete a language textdomain JSON file if present.
	 */
	public function deleteLanguageFile(string $lang, string $textdomain): void
	{
		$path = $this->getLanguageDir($lang) . '/' . $textdomain . '.json';
		if (is_file($path)) {
			unlink($path);
		}
	}
}
