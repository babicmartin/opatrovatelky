<?php

/**
 * PostToolUse hook: validate PHP syntax with the project's PHP 8.5 binary.
 * Replaces nette-lint's lint-php (which runs system PHP 8.2), disabled in .nette-claude.json.
 */

const PHP_85 = 'C:/wamp64/bin/php/php8.5.0/php.exe';

$input = json_decode((string) file_get_contents('php://stdin'));
$filePath = $input->tool_input->file_path ?? '';

if (!in_array(pathinfo($filePath, PATHINFO_EXTENSION), ['php', 'phpt'], true) || !file_exists($filePath)) {
	exit(0);
}

exec(escapeshellarg(PHP_85) . ' -n -l ' . escapeshellarg($filePath) . ' 2>&1', $output, $exitCode);

if ($exitCode !== 0) {
	fwrite(STDERR, "PHP 8.5 syntax error in $filePath:\n" . implode("\n", $output) . "\n");
	exit(2);
}
