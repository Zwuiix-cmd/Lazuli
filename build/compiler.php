<?php

/*
 *
 *  _                       _ _
 * | |                     | (_)
 * | |     __ _ _____   _  | |_
 * | |    / _` |_  / | | | | | |
 * | |___| (_| |/ /| |_| | | | |
 * \____/ \__,_/___|\__,_|_|_|_|
 *
 * Lazuli - A PocketMine-MP plugin adding missing vanilla blocks.
 *
 * Copyright 2026 Zwuiix
 * Licensed under the Apache License, Version 2.0.
 *
 * You may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *     http://www.apache.org/licenses/LICENSE-2.0
 *
 * @author Zwuiix
 * @link https://github.com/Zwuiix-cmd/Lazuli
 *
 *
 */

enum Style : string
{
	case Reset = "\033[0m";
	case Bold = "\033[1m";
	case Dim = "\033[2m";
	case Red = "\033[31m";
	case Green = "\033[32m";
	case Yellow = "\033[33m";
	case Cyan = "\033[36m";
}

function verify_environment() : void
{
	if (!Phar::canWrite()) {
		echo format_text("\n[ERROR] Phar creation is disabled in your php.ini.\n", Style::Red, Style::Bold);
		echo format_text("        Please set 'phar.readonly = 0' in your CLI php.ini file.\n\n", Style::Dim);
		exit(1);
	}
	if (!class_exists('ZipArchive')) {
		echo format_text("\n[ERROR] ZipArchive extension is missing.\n", Style::Red, Style::Bold);
		echo format_text("        Please enable the zip extension in your php.ini to download libraries.\n\n", Style::Dim);
		exit(1);
	}
}

function get_yaml_value(string $yaml, string $key) : ?string
{
	if (preg_match('/^' . preg_quote($key, '/') . '\s*:\s*(.+)$/m', $yaml, $matches)) {
		return trim($matches[1], "\"' \t\n\r\0\x0B");
	}
	return null;
}

function get_target_namespace(string $basePath) : string
{
	$pluginYmlPath = $basePath . DIRECTORY_SEPARATOR . 'plugin.yml';
	if (!file_exists($pluginYmlPath)) {
		return "App";
	}

	$yaml = file_get_contents($pluginYmlPath);
	$prefix = get_yaml_value($yaml, 'src-namespace-prefix');
	if ($prefix) {
		return trim($prefix, '\\');
	}

	$main = get_yaml_value($yaml, 'main');
	if ($main) {
		$parts = explode('\\', $main);
		array_pop($parts);
		return implode('\\', $parts);
	}

	return "App";
}

function apply_global_shading(string $content, array $antigenMap) : string
{
	foreach ($antigenMap as $original => $new) {
		$content = preg_replace('/namespace\s+' . preg_quote($original, '/') . '(\s*[;\\\\])/m', 'namespace ' . $new . '$1', $content);

		$content = preg_replace('/use\s+(function\s+|const\s+)?' . preg_quote($original, '/') . '(\s*[;\\\\])/m', 'use $1' . $new . '$2', $content);

		$content = preg_replace('/(?<![\w\\\\])\\\\' . preg_quote($original, '/') . '(\s*[;\\\\])/m', '\\' . $new . '$1', $content);

		$originalStr = str_replace('\\', '\\\\', $original);
		$newStr = str_replace('\\', '\\\\', $new);
		$content = str_replace($originalStr, $newStr, $content);
	}

	return $content;
}

/**
 * @return array<string, string>
 */
function read_local_library(string $path) : array
{
	$files = [];
	foreach (['virion.yml', 'LICENSE'] as $name) {
		$content = @file_get_contents($path . '/' . $name);
		if ($content === false) {
			throw new RuntimeException("Cannot read {$name} from {$path}");
		}
		$files[$name] = $content;
	}

	$source = $path . '/src';
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
	foreach ($iterator as $file) {
		if ($file->isFile() && $file->getExtension() === 'php') {
			$relative = substr($file->getPathname(), strlen($source) + 1);
			$content = file_get_contents($file->getPathname());
			if ($content === false) {
				throw new RuntimeException("Cannot read {$relative} from {$path}");
			}
			$files['src/' . str_replace('\\', '/', $relative)] = $content;
		}
	}

	return $files;
}

/**
 * @return array<string, string>
 */
function download_library(string $repo, string $version) : array
{
	$url = "https://codeload.github.com/{$repo}/zip/refs/tags/{$version}";
	$context = stream_context_create([
		'http' => [
			'header' => "User-Agent: Lazuli-Compiler/1.0\r\n",
			'timeout' => 20,
		]
	]);
	$data = @file_get_contents($url, false, $context);
	if ($data === false) {
		throw new RuntimeException("Failed to download {$repo} {$version} from {$url}");
	}
	$temporary = tempnam(sys_get_temp_dir(), 'lazuli-');
	if ($temporary === false) {
		throw new RuntimeException('Failed to allocate a temporary ZIP file');
	}
	try {
		$zip = new ZipArchive();
		if (file_put_contents($temporary, $data) !== strlen($data) || $zip->open($temporary) !== true) {
			throw new RuntimeException("Invalid ZIP for {$repo} {$version}");
		}
		try {
			$files = [];
			for ($i = 0; $i < $zip->numFiles; $i++) {
				$name = $zip->getNameIndex($i);
				if ($name === false || !str_contains($name, '/')) {
					continue;
				}
				$relative = explode('/', $name, 2)[1];
				if (!in_array($relative, ['virion.yml', 'LICENSE'], true)
					&& !(str_starts_with($relative, 'src/') && str_ends_with($relative, '.php'))) {
					continue;
				}
				$content = $zip->getFromIndex($i);
				if ($content === false || isset($files[$relative])) {
					throw new RuntimeException("Cannot read {$relative} from {$repo} {$version}");
				}
				$files[$relative] = $content;
			}
			return $files;
		} finally {
			$zip->close();
		}
	} finally {
		unlink($temporary);
	}
}

function process_libraries(string $basePath, string $targetNamespace) : array
{
	$json = @file_get_contents($basePath . '/libraries.json');
	$libraries = $json !== false ? json_decode($json, true, flags: JSON_THROW_ON_ERROR) : null;
	if (!is_array($libraries) || $libraries === []) {
		throw new RuntimeException('Missing or invalid libraries.json');
	}

	$libFiles = [];
	$licenses = [];
	$antigenMap = [];
	$localRemotePack = getenv('LAZULI_REMOTE_PACK_DIR');
	foreach ($libraries as $repo => $version) {
		if (!is_string($repo) || !preg_match('~^[\w.-]+/[\w.-]+$~D', $repo)
			|| !is_string($version) || !preg_match('/^v?\d+\.\d+\.\d+$/D', $version)) {
			throw new RuntimeException('Libraries must specify an owner/repository and a release tag');
		}

		echo format_text("    -> Loading library: {$repo} ({$version})\n", Style::Cyan);
		$files = $repo === 'Zwuiix-cmd/remote-pack' && $localRemotePack !== false && $localRemotePack !== ''
			? read_local_library($localRemotePack)
			: download_library($repo, $version);

		$antigen = get_yaml_value($files['virion.yml'] ?? '', 'antigen');
		$sourceVersion = get_yaml_value($files['virion.yml'] ?? '', 'version');
		if ($antigen === null || !preg_match('~^[A-Za-z_][A-Za-z_0-9]*(?:\\\\[A-Za-z_][A-Za-z_0-9]*)*$~D', $antigen)
			|| $sourceVersion !== ltrim($version, 'v') || isset($antigenMap[$antigen]) || !isset($files['LICENSE'])) {
			throw new RuntimeException("Invalid virion metadata or missing license for {$repo} {$version}");
		}

		$antigenMap[$antigen] = $targetNamespace . '\\Libs\\' . $antigen;
		$antigenPath = str_replace('\\', '/', $antigen);
		$count = 0;
		foreach ($files as $relative => $content) {
			if (!str_starts_with($relative, 'src/')) {
				continue;
			}
			$path = substr($relative, strlen('src/'));
			if (in_array('..', explode('/', $path), true) || str_contains($path, '\\')) {
				throw new RuntimeException("Invalid PHP source path for {$repo}: {$relative}");
			}
			$target = 'src/Libs/' . (str_starts_with($path, $antigenPath . '/') ? $path : $antigenPath . '/' . $path);
			if (isset($libFiles[$target])) {
				throw new RuntimeException("Duplicate bundled file {$target}");
			}
			$libFiles[$target] = $content;
			$count++;
		}
		if ($count === 0) {
			throw new RuntimeException("No PHP sources found for {$repo} {$version}");
		}
		$licenses['licenses/' . $repo . '.txt'] = $files['LICENSE'];
	}

	foreach ([
		'src/Libs/zwuiix/remotepack/RemotePack.php',
		'src/Libs/zwuiix/remotepack/FetchPackAsyncTask.php',
		'src/Libs/muqsit/simplepackethandler/SimplePacketHandler.php',
	] as $required) {
		if (!isset($libFiles[$required])) {
			throw new RuntimeException("Required bundled source is missing: {$required}");
		}
	}

	uksort($antigenMap, fn($a, $b) => strlen($b) <=> strlen($a));

	return ['files' => $libFiles, 'map' => $antigenMap, 'licenses' => $licenses];
}

function get_build_files(string $basePath) : array
{
	$phpFiles = [];
	$otherFiles = [];
	$directories = ['src', 'resources'];

	foreach ($directories as $dir) {
		$path = $basePath . DIRECTORY_SEPARATOR . $dir;
		if (!is_dir($path)) {
			continue;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
		);

		/** @var SplFileInfo $file */
		foreach ($iterator as $file) {
			$realPath = $file->getRealPath();
			$localPath = str_replace($basePath . DIRECTORY_SEPARATOR, '', $realPath);
			$localPath = str_replace('\\', '/', $localPath);

			if (pathinfo($realPath, PATHINFO_EXTENSION) === 'php' && str_starts_with($localPath, 'src/')) {
				$phpFiles[$localPath] = file_get_contents($realPath);
			} else {
				$otherFiles[$localPath] = $realPath;
			}
		}
	}

	$pluginYml = $basePath . DIRECTORY_SEPARATOR . 'plugin.yml';
	if (file_exists($pluginYml)) {
		$otherFiles['plugin.yml'] = $pluginYml;
	}
	$otherFiles['LICENSE'] = $basePath . DIRECTORY_SEPARATOR . 'LICENSE';

	return ['php' => $phpFiles, 'other' => $otherFiles];
}

function compile_phar(string $outputPath, array $physicalOtherFiles, array $virtualShadedFiles) : void
{
	if (file_exists($outputPath)) {
		@unlink($outputPath);
	}

	$outDir = dirname($outputPath);
	if (!is_dir($outDir)) {
		mkdir($outDir, 0777, true);
	}

	$phar = new Phar($outputPath, 0, basename($outputPath));
	$phar->setSignatureAlgorithm(Phar::SHA1);
	$phar->startBuffering();

	foreach ($physicalOtherFiles as $localPath => $realPath) {
		$phar->addFile($realPath, $localPath);
	}

	foreach ($virtualShadedFiles as $localPath => $content) {
		$phar->addFromString($localPath, $content);
	}

	$phar->setStub("<?php __HALT_COMPILER();");
	$phar->stopBuffering();
}

function print_header() : void
{
	echo "\n";
	echo format_text(" Lazuli COMPILER ", Style::Bold, Style::Cyan);
	echo sprintf(" Target: %s\n\n", format_text("Lazuli.phar", Style::Bold));
}

function print_summary(string $outputPath, int $fileCount, float $executionTime) : void
{
	$totalTime = number_format($executionTime, 2);
	$size = file_exists($outputPath) ? round(filesize($outputPath) / 1024 / 1024, 2) : 0;

	echo format_text("  [SUMMARY]", Style::Bold) . "\n";
	echo format_text("    Packaged  : ", Style::Dim) . format_text((string) $fileCount, Style::Cyan) . " files\n";
	echo format_text("    Size      : ", Style::Dim) . format_text($size . " MB", Style::Cyan) . "\n";
	echo format_text("    Time      : ", Style::Dim) . format_text($totalTime . "s", Style::Cyan) . "\n\n";

	echo "  " . format_text("✓ Build completed successfully.", Style::Green) . "\n\n";
}

function format_text(string $message, Style ...$styles) : string
{
	$formatted = '';
	foreach ($styles as $style) {
		$formatted .= $style->value;
	}
	return $formatted . $message . Style::Reset->value;
}

verify_environment();
print_header();

$basePath = dirname(__DIR__);
$outputPath = $basePath . '/Lazuli.phar';
$startTime = microtime(true);

$targetNamespace = get_target_namespace($basePath);
echo format_text("  » Project Namespace : ", Style::Dim) . format_text($targetNamespace, Style::Cyan) . "\n";
echo format_text("  » Gathering files and injecting...\n", Style::Dim);

$pluginData = get_build_files($basePath);
try {
	$librariesData = process_libraries($basePath, $targetNamespace);
} catch (Throwable $e) {
	fwrite(STDERR, format_text("[ERROR] " . $e->getMessage() . "\n", Style::Red));
	exit(1);
}

$pluginPhpFiles = $pluginData['php'];
$otherFiles = $pluginData['other'];

$rawLibFiles = $librariesData['files'];
$antigenMap = $librariesData['map'];

echo format_text("  » Remapping namespaces globally...\n", Style::Dim);
$finalVirtualFiles = [];

$allPhpFilesToShade = array_merge($pluginPhpFiles, $rawLibFiles);

foreach ($allPhpFilesToShade as $localPath => $rawContent) {
	if (!empty($antigenMap)) {
		$finalVirtualFiles[$localPath] = apply_global_shading($rawContent, $antigenMap);
	} else {
		$finalVirtualFiles[$localPath] = $rawContent;
	}
}

echo format_text("  » Compiling Phar...", Style::Dim) . "\r";
compile_phar($outputPath, $otherFiles, $finalVirtualFiles + $librariesData['licenses']);

$endTime = microtime(true);
$totalFiles = count($otherFiles) + count($finalVirtualFiles) + count($librariesData['licenses']);

echo str_repeat(" ", 60) . "\r";
print_summary($outputPath, $totalFiles, $endTime - $startTime);
