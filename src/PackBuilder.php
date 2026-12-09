<?php

declare(strict_types=1);

namespace Totoglu\ProcessWireTranslations;

use RuntimeException;
use ZipArchive;

/**
 * Builds flat, ProcessWire-ready <lang>.zip archives and SHA-256 checksums.
 */
final class PackBuilder
{
	public function __construct(
		private readonly PackRepository $repository
	) {
	}

	/**
	 * Build downloadable ZIP archives for the specified language codes.
	 *
	 * @param list<string> $languages
	 * @return list<array{code: string, filename: string, path: string, files: int, bytes: int, sha256: string}>
	 */
	public function build(array $languages, string $outDir, bool $withBase = false): array
	{
		if (!class_exists(ZipArchive::class)) {
			throw new RuntimeException('PHP ZipArchive extension is required to build language pack archives.');
		}

		$outDir = rtrim($outDir, '/\\');
		if (!is_dir($outDir) && !mkdir($outDir, 0775, true) && !is_dir($outDir)) {
			throw new RuntimeException("Unable to create build output directory: {$outDir}");
		}

		$targets = $languages;
		if ($withBase && !in_array('en', $targets, true)) {
			array_unshift($targets, 'en');
		}

		$artifacts = [];
		$checksumLines = [];

		foreach ($targets as $code) {
			$pack = $this->repository->readPack($code);
			if ($pack === []) {
				throw new RuntimeException("Cannot build {$code}.zip: no wire--*.json files found in {$code}/.");
			}

			$zipFilename = $code . '.zip';
			$zipPath = $outDir . '/' . $zipFilename;
			if (is_file($zipPath)) {
				unlink($zipPath);
			}

			$zip = new ZipArchive();
			$opened = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
			if ($opened !== true) {
				throw new RuntimeException("Failed to create ZIP archive: {$zipPath} (code {$opened})");
			}

			ksort($pack);
			$entryCount = 0;

			foreach ($pack as $textdomain => $data) {
				$entryName = $textdomain . '.json';
				if ($code === 'en') {
					// Strip base-only metadata so en.zip is also valid ProcessWire LanguageTranslator JSON.
					$cleanTranslations = [];
					foreach ($data['translations'] as $hash => $entry) {
						$text = isset($entry['text']) && is_string($entry['text']) ? $entry['text'] : '';
						if ($text !== '') {
							$cleanTranslations[(string) $hash] = ['text' => $text];
						}
					}
					$payload = [
						'file' => $data['file'],
						'textdomain' => $data['textdomain'],
						'translations' => $cleanTranslations,
					];
					$content = json_encode($payload, PackRepository::JSON_FLAGS) . "\n";
				} else {
					$sourcePath = $this->repository->getLanguageDir($code) . '/' . $entryName;
					$content = file_get_contents($sourcePath);
					if ($content === false) {
						$zip->close();
						throw new RuntimeException("Unable to read {$sourcePath}");
					}
				}

				if (!$zip->addFromString($entryName, $content)) {
					$zip->close();
					throw new RuntimeException("Failed to add {$entryName} to {$zipPath}");
				}

				$zip->setMtimeName($entryName, 0);
				$entryCount++;
			}

			if (!$zip->close()) {
				throw new RuntimeException("Failed to finalize ZIP archive: {$zipPath}");
			}

			// Verify archive integrity by reopening and checking entry count.
			$verifyZip = new ZipArchive();
			if ($verifyZip->open($zipPath) !== true || $verifyZip->numFiles !== $entryCount) {
				$verifyZip->close();
				throw new RuntimeException("ZIP verification failed for {$zipPath}");
			}
			$verifyZip->close();

			$sha256 = hash_file('sha256', $zipPath);
			if ($sha256 === false) {
				throw new RuntimeException("Unable to hash {$zipPath}");
			}

			$bytes = filesize($zipPath);
			$artifacts[] = [
				'code' => $code,
				'filename' => $zipFilename,
				'path' => $zipPath,
				'files' => $entryCount,
				'bytes' => $bytes !== false ? $bytes : 0,
				'sha256' => $sha256,
			];
			$checksumLines[] = "{$sha256}  {$zipFilename}";
		}

		$checksumPath = $outDir . '/checksums.sha256';
		if (file_put_contents($checksumPath, implode("\n", $checksumLines) . "\n", LOCK_EX) === false) {
			throw new RuntimeException("Unable to write checksums file: {$checksumPath}");
		}

		return $artifacts;
	}
}
