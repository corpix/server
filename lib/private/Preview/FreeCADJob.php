<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OC\Preview;

use OCP\BackgroundJob\QueuedJob;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use OCP\IImage;
use OCP\IPreview;
use OCP\Server;
use Psr\Log\LoggerInterface;

class FreeCADJob extends QueuedJob {
	private IConfig $config;
	private array $tmpFiles = [];

	public function __construct(IConfig $config) {
		$this->config = $config;
	}

	protected function run(array $arguments): void {
		$fileId = $arguments['fileId'];
		$maxX = $arguments['maxX'];
		$maxY = $arguments['maxY'];

		$root = Server::get(IRootFolder::class);
		$user = $root->getUser();
		if ($user === null) {
			return;
		}
		$file = $root->getById($fileId)[0];

		$binary = $this->config->getSystemValue('preview_freecad_path');

		if (!is_string($binary)) {
			return;
		}

		$absPath = $this->getLocalFile($file);
		if ($absPath === false) {
			Server::get(LoggerInterface::class)->error(
				'Failed to get local file to generate thumbnail for: ' . $file->getPath(),
				['app' => 'core']
			);
			return;
		}

		$command = [$binary, $absPath];

		$proc = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
		$returnCode = -1;
		$output = '';
		if (is_resource($proc)) {
			$stdout = stream_get_contents($pipes[1]);
			$stderr = trim(stream_get_contents($pipes[2]));
			$returnCode = proc_close($proc);
			$output = $stderr;
		}

		if ($returnCode === 0) {
			$image = new \OCP\Image();
			$image->loadFromData($stdout);
			if ($image->valid()) {
				$previewManager = Server::get(IPreview::class);
				$preview = $previewManager->createPreview($file, $image->data(), 'image/png');
				$previewManager->savePreview($preview);
			}
		} else {
			$logger = Server::get(LoggerInterface::class);
			$logger->info('FreeCAD preview generation failed Output: {output}', ['app' => 'core', 'output' => $output]);
		}

		$this->cleanTmpFiles();
	}

	private function useTempFile(\OCP\Files\File $file): bool {
		return $file->isEncrypted() || !$file->getStorage()->isLocal();
	}

	private function getLocalFile(\OCP\Files\File $file, ?int $maxSize = null): string|false {
		if ($this->useTempFile($file)) {
			$absPath = Server::get(ITempManager::class)->getTemporaryFile();

			if ($absPath === false) {
				Server::get(LoggerInterface::class)->error(
					'Failed to get local file to generate thumbnail for: ' . $file->getPath(),
					['app' => 'core']
				);
				return false;
			}

			$content = $file->fopen('r');
			if ($content === false) {
				return false;
			}

			if ($maxSize) {
				$content = stream_get_contents($content, $maxSize);
			}

			file_put_contents($absPath, $content);
			$this->tmpFiles[] = $absPath;
			return $absPath;
		} else {
			$path = $file->getStorage()->getLocalFile($file->getInternalPath());
			if (is_string($path)) {
				return $path;
			} else {
				return false;
			}
		}
	}

	private function cleanTmpFiles(): void {
		foreach ($this->tmpFiles as $tmpFile) {
			unlink($tmpFile);
		}

		$this->tmpFiles = [];
	}
}
