<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OC\Preview;

use OCP\Files\File;
use OCP\Files\FileInfo;
use OCP\IConfig;
use OCP\IImage;
use OCP\BackgroundJob\IJobList;

class FreeCAD extends ProviderV2 {
	private IConfig $config;
	private IJobList $jobList;
	private ?string $binary = null;

	public function __construct(IConfig $config, IJobList $jobList, array $options = []) {
		parent::__construct($options);
		$this->config = $config;
		$this->jobList = $jobList;
	}

	public function getMimeType(): string {
		return 'application/x-extension-fcstd';
	}

	public function isAvailable(FileInfo $file): bool {
		$enabledProviders = $this->config->getSystemValue('enabledPreviewProviders', []);
		if (!in_array(self::class, $enabledProviders, true)) {
			return false;
		}

		if (is_null($this->binary)) {
			$this->binary = $this->config->getSystemValue('preview_freecad_path');
		}
		return is_string($this->binary) && is_executable($this->binary);
	}

	public function getThumbnail(File $file, int $maxX, int $maxY): ?IImage {
		if (!$this->isAvailable($file)) {
			return null;
		}

		$job = new FreeCADJob($this->config);
		$job->setArgument([
			'fileId' => $file->getId(),
			'maxX' => $maxX,
			'maxY' => $maxY,
		]);
		$this->jobList->add($job);

		return null;
	}
}
