<?php

/*
 * SPDX-FileCopyrightText: 2026 Thomas Vincent <thomasvincent@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * This file is part of plugin_doctor, a plugin for Cacti.
 * https://github.com/somethingwithproof/plugin_doctor
 *
 * This program is free software; you can redistribute it and/or modify it
 * under the terms of the GNU General Public License as published by the Free
 * Software Foundation; either version 2 of the License, or (at your option)
 * any later version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or
 * FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for
 * more details.
 */

require_once __DIR__ . '/CactiStubs.php';
require_once dirname(__DIR__) . '/doctor_functions.php';

test('result counts include pass warning and failure outcomes', function () {
	$results = [
		doctor_result('one', 'Test', 'pass', 'One', 'Passed'),
		doctor_result('two', 'Test', 'warn', 'Two', 'Warning'),
		doctor_result('three', 'Test', 'fail', 'Three', 'Failed'),
		doctor_result('four', 'Test', 'pass', 'Four', 'Passed')
	];

	expect(doctor_result_counts($results))->toBe(['pass' => 2, 'warn' => 1, 'fail' => 1]);
});

test('unknown repairs fail closed', function () {
	$result = doctor_run_repair('not_registered');

	expect($result['status'])->toBe('fail')
		->and($result['repairable'])->toBeFalse();
});

test('runtime directory repair is the only initial allow-listed repair', function () {
	expect(array_keys(doctor_available_repairs()))->toBe(['runtime_directories']);
});

test('PHP memory values are converted to bytes', function () {
	expect(doctor_ini_bytes('-1'))->toBe(-1)
		->and(doctor_ini_bytes('128M'))->toBe(134217728)
		->and(doctor_ini_bytes('1G'))->toBe(1073741824)
		->and(doctor_ini_bytes('512K'))->toBe(524288);
});

test('MariaDB compatibility prefixes do not hide the server version', function () {
	$identity = doctor_database_identity('5.5.5-10.11.6-MariaDB-0+deb12u1');

	expect($identity['server'])->toBe('MariaDB')
		->and($identity['version'])->toBe('10.11.6');
});

test('MySQL server versions are identified', function () {
	$identity = doctor_database_identity('8.0.36-0ubuntu0.22.04.1');

	expect($identity['server'])->toBe('MySQL')
		->and($identity['version'])->toBe('8.0.36');
});

test('attribute escaping works without a Cacti helper', function () {
	expect(doctor_html_escape_attr('value\'"<'))->toBe('value&#039;&quot;&lt;');
});

test('legacy Cacti defaults to its historical PHP floor', function () {
	expect(doctor_check_php_version('5.4.45', doctor_test_directory(), '1.2.30')['status'])->toBe('pass');
});

test('parent paths are resolved without the PHP 7 dirname levels argument', function () {
	expect(doctor_parent_directory('/srv/cacti/plugins/doctor', 2))->toBe('/srv/cacti');
});

test('configured binaries must carry the expected file name before Doctor executes them', function () {
	expect(doctor_binary_execution_refusal('path_rrdtool', '/usr/bin/rrdtool', false))->toBe('')
		->and(doctor_binary_execution_refusal('path_php_binary', '/usr/bin/php8.2', false))->toBe('')
		->and(doctor_binary_execution_refusal('path_snmpwalk', 'C:/net-snmp/bin/snmpwalk.exe', false))->toBe('')
		->and(doctor_binary_execution_refusal('path_rrdtool', '/tmp/payload.sh', false))->not->toBe('')
		->and(doctor_binary_execution_refusal('path_php_binary', '/bin/sh', false))->not->toBe('')
		->and(doctor_binary_execution_refusal('path_unknown', '/usr/bin/rrdtool', false))->not->toBe('');
});

test('configured binaries are never executed with root privileges', function () {
	expect(doctor_binary_execution_refusal('path_rrdtool', '/usr/bin/rrdtool', true))->not->toBe('');
});

test('a misnamed RRDtool path is reported without being executed', function () {
	$directory = doctor_test_directory();
	$marker    = $directory . '/executed';
	$GLOBALS['doctor_test_settings'] = [
		'path_rrdtool' => doctor_test_executable($directory, 'payload', 'touch ' . escapeshellarg($marker))
	];

	$results = doctor_check_required_binaries(false);

	expect($results[1]['id'])->toBe('binary.rrdtool')
		->and($results[1]['status'])->toBe('warn')
		->and(file_exists($marker))->toBeFalse();
});

test('a misnamed PHP CLI path is not executed to list extensions', function () {
	$directory = doctor_test_directory();
	$marker    = $directory . '/executed';
	$GLOBALS['doctor_test_settings'] = [
		'path_php_binary' => doctor_test_executable($directory, 'payload', 'touch ' . escapeshellarg($marker))
	];

	$result = doctor_check_cli_php_extensions(false);

	expect($result['status'])->toBe('warn')
		->and(file_exists($marker))->toBeFalse();
});

test('a correctly named binary is not executed when Doctor runs as root', function () {
	$directory = doctor_test_directory();
	$marker    = $directory . '/executed';
	$GLOBALS['doctor_test_settings'] = [
		'path_rrdtool' => doctor_test_executable($directory, 'rrdtool', 'touch ' . escapeshellarg($marker) . '; echo "RRDtool 1.7.2"')
	];

	$results = doctor_check_required_binaries(true);

	expect($results[1]['status'])->toBe('warn')
		->and(file_exists($marker))->toBeFalse();
});

test('running as root is reported because writability results describe root', function () {
	expect(doctor_check_privileges(true)['status'])->toBe('warn')
		->and(doctor_check_privileges(false)['status'])->toBe('pass');
});

test('Cacti 1.3 requires the PHP release its composer.json declares', function () {
	$base = doctor_test_directory();
	file_put_contents($base . '/composer.json', '{"require":{"php":"^8.3"}}');
	expect(doctor_check_php_version('8.2.30', $base, '1.3.0-dev')['status'])->toBe('fail')
		->and(doctor_check_php_version('8.3.0', $base, '1.3.0-dev')['status'])->toBe('pass')
		->and(doctor_check_php_version('9.0.0', $base, '1.3.0-dev')['status'])->toBe('fail');
});

test('the RRDtool floor follows the oldest release each Cacti branch supports', function () {
	unset($GLOBALS['rrdtool_versions']);

	expect(doctor_rrdtool_minimum_version('1.2.20'))->toBe('1.3.0')
		->and(doctor_rrdtool_minimum_version('1.3.0'))->toBe('1.5.0');
});

test('the RRDtool floor is read from Cacti when its version list is loaded', function () {
	$GLOBALS['rrdtool_versions'] = ['1.6.0' => 'RRDtool 1.6+', '1.7.0' => 'RRDtool 1.7+'];

	expect(doctor_rrdtool_minimum_version('1.3.0'))->toBe('1.6.0');

	unset($GLOBALS['rrdtool_versions']);
});

test('a 15-second poller interval is accepted', function () {
	unset($GLOBALS['poller_intervals']);
	$GLOBALS['doctor_test_settings'] = ['poller_type' => '1', 'poller_interval' => '15'];

	expect(doctor_check_poller_configuration()['status'])->toBe('pass');
});

test('poller intervals are read from Cacti when its interval list is loaded', function () {
	$GLOBALS['poller_intervals']     = [45 => 'Every 45 Seconds'];
	$GLOBALS['doctor_test_settings'] = ['poller_type' => '1', 'poller_interval' => '45'];

	expect(doctor_check_poller_configuration()['status'])->toBe('pass');

	unset($GLOBALS['poller_intervals']);
});

test('an unset PHP timezone is reported even though PHP falls back to UTC', function () {
	$result = doctor_evaluate_php_configuration('-1', 0, '', '8.2.0');

	expect($result['status'])->toBe('warn')
		->and($result['detail'])->toContain('date.timezone');
});

test('memory below the Cacti recommendation of 400M warns on PHP 7 and newer', function () {
	expect(doctor_evaluate_php_configuration('256M', 0, 'UTC', '8.2.0')['status'])->toBe('warn')
		->and(doctor_evaluate_php_configuration('400M', 0, 'UTC', '8.2.0')['status'])->toBe('pass');
});

test('memory below the Cacti recommendation of 800M warns on PHP 5', function () {
	expect(doctor_evaluate_php_configuration('512M', 0, 'UTC', '5.6.40')['status'])->toBe('warn')
		->and(doctor_evaluate_php_configuration('800M', 0, 'UTC', '5.6.40')['status'])->toBe('pass');
});

test('the log directory follows the configured Cacti log file', function () {
	$GLOBALS['doctor_test_settings'] = ['path_cactilog' => '/var/log/cacti/cacti.log'];

	$directories = doctor_runtime_directories('/srv/cacti');

	expect($directories['log'])->toBe('/var/log/cacti')
		->and($directories['cache'])->toBe('/srv/cacti/cache')
		->and($directories['rra'])->toBe('/srv/cacti/rra');
});

test('the log directory defaults to the installation when no log file is configured', function () {
	$GLOBALS['doctor_test_settings'] = [];

	expect(doctor_runtime_directories('/srv/cacti')['log'])->toBe('/srv/cacti/log');
});

test('the cache directory follows the Cacti 1.3 cache path', function () {
	$code = 'define("CACTI_PATH_CACHE", "/var/cache/cacti");'
		. 'require ' . var_export(__DIR__ . '/CactiStubs.php', true) . ';'
		. 'require ' . var_export(dirname(__DIR__) . '/doctor_functions.php', true) . ';'
		. 'echo doctor_runtime_directories("/srv/cacti")["cache"];';

	expect(shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code)))->toBe('/var/cache/cacti');
});

test('PHP startup warnings do not hide the CLI extension list', function () {
	$scanDirectory = doctor_test_directory();
	file_put_contents($scanDirectory . '/zz-doctor.ini', "display_errors=On\ndisplay_startup_errors=On\nextension=doctor_missing_extension\n");
	$previous = getenv('PHP_INI_SCAN_DIR');
	putenv('PHP_INI_SCAN_DIR=' . $scanDirectory);
	$GLOBALS['doctor_test_settings'] = ['path_php_binary' => PHP_BINARY];

	$result = doctor_check_cli_php_extensions(false);

	putenv($previous === false ? 'PHP_INI_SCAN_DIR' : 'PHP_INI_SCAN_DIR=' . $previous);

	expect($result['detail'])->not->toContain('did not return a valid extension list');
});

test('a poller that keeps starting but never completes is stale', function () {
	$GLOBALS['doctor_test_settings'] = ['poller_interval' => '300', 'poller_lastrun_1' => (string) time()];
	$GLOBALS['doctor_test_cells']    = ['SELECT UNIX_TIMESTAMP(last_update) FROM poller WHERE id = 1' => (string) (time() - 7200)];

	expect(doctor_check_poller_freshness()['status'])->toBe('fail');
});

test('a recently completed poll is fresh', function () {
	$GLOBALS['doctor_test_settings'] = ['poller_interval' => '300'];
	$GLOBALS['doctor_test_cells']    = ['SELECT UNIX_TIMESTAMP(last_update) FROM poller WHERE id = 1' => (string) (time() - 60)];

	expect(doctor_check_poller_freshness()['status'])->toBe('pass');
});

test('a future main poll warns until a current report arrives', function () {
	$sql = 'SELECT UNIX_TIMESTAMP(last_update) FROM poller WHERE id = 1';
	$GLOBALS['doctor_test_cells'] = [$sql => (string) (time() + 7200)];

	$result = doctor_check_poller_freshness();
	expect($result['status'])->toBe('warn')
		->and($result['assessment'])->toBe('not_assessed')
		->and($result['detail'])->toContain('future');

	$GLOBALS['doctor_test_cells'][$sql] = (string) time();
	expect(doctor_check_poller_freshness()['status'])->toBe('pass');
});

test('failed poller queries cannot establish freshness or an empty remote list', function () {
	$GLOBALS['doctor_test_cells'] = ['SELECT UNIX_TIMESTAMP(last_update) FROM poller WHERE id = 1' => false];
	$GLOBALS['doctor_test_rows'] = [
		"SELECT id, name, UNIX_TIMESTAMP(last_update) AS last_update FROM poller WHERE id > 1 AND disabled = ''" => false
	];

	foreach ([doctor_check_poller_freshness(), doctor_check_remote_pollers()] as $result) {
		expect($result['status'])->toBe('warn')
			->and($result['assessment'])->toBe('not_assessed')
			->and($result['detail'])->toContain('could not read');
	}
	$GLOBALS['doctor_test_rows'] = [];
	expect(doctor_check_remote_pollers()['status'])->toBe('pass');
});

test('a poller that has never completed warns', function () {
	$GLOBALS['doctor_test_settings'] = ['poller_interval' => '300', 'poller_lastrun_1' => (string) time()];
	$GLOBALS['doctor_test_cells']    = ['SELECT UNIX_TIMESTAMP(last_update) FROM poller WHERE id = 1' => '0'];

	expect(doctor_check_poller_freshness()['status'])->toBe('warn');
});

test('the runtime repair creates a missing directory inside the installation', function () {
	$base = doctor_test_directory();

	$result = doctor_repair_runtime_directories($base, ['cache' => $base . '/cache'], false);

	expect($result['status'])->toBe('pass')
		->and(is_dir($base . '/cache'))->toBeTrue();
});

test('the runtime repair refuses symbolic links', function () {
	$base   = doctor_test_directory();
	$target = doctor_test_directory();
	chmod($target, 0500);
	symlink($target, $base . '/cache');

	$result = doctor_repair_runtime_directories($base, ['cache' => $base . '/cache'], false);
	clearstatcache();

	expect($result['status'])->toBe('fail')
		->and($result['detail'])->toContain('symbolic links')
		->and(fileperms($target) & 0777)->toBe(0500);
})->skip(function_exists('posix_geteuid') && posix_geteuid() === 0, 'root can write a 0500 directory');

test('the runtime repair refuses directories outside the installation', function () {
	$base    = doctor_test_directory();
	$outside = doctor_test_directory();

	$result = doctor_repair_runtime_directories($base, ['log' => $outside . '/log'], false);

	expect($result['status'])->toBe('fail')
		->and($result['detail'])->toContain('outside the Cacti installation')
		->and(file_exists($outside . '/log'))->toBeFalse();
});

test('the runtime repair refuses to run as root', function () {
	$base = doctor_test_directory();

	$result = doctor_repair_runtime_directories($base, ['cache' => $base . '/cache'], true);

	expect($result['status'])->toBe('fail')
		->and(file_exists($base . '/cache'))->toBeFalse();
});

test('the runtime repair does not report success for a file in place of a directory', function () {
	$base = doctor_test_directory();
	file_put_contents($base . '/cache', '');

	expect(doctor_repair_runtime_directories($base, ['cache' => $base . '/cache'], false)['status'])->toBe('fail');
});

test('a world-readable configuration file warns because it holds database credentials', function () {
	$path = doctor_test_directory() . '/config.php';
	file_put_contents($path, '<?php');
	chmod($path, 0644);

	$result = doctor_check_config_file_security($path);

	expect($result['status'])->toBe('warn')
		->and($result['detail'])->toContain('readable by all local users');
});

test('a configuration file restricted to its owner and group passes', function () {
	$path = doctor_test_directory() . '/config.php';
	file_put_contents($path, '<?php');
	chmod($path, 0640);

	expect(doctor_check_config_file_security($path)['status'])->toBe('pass');
});

test('the runtime repair never follows the configured log file into code directories', function () {
	$base = doctor_test_directory();
	mkdir($base . '/include', 0555);
	$GLOBALS['doctor_test_settings'] = ['path_cactilog' => $base . '/include/cacti.log'];

	doctor_repair_runtime_directories($base, null, false);
	clearstatcache();

	expect(fileperms($base . '/include') & 0777)->toBe(0555);
});

test('the runtime repair skips healthy directories outside the installation', function () {
	$base    = doctor_test_directory();
	$outside = doctor_test_directory();

	$result = doctor_repair_runtime_directories($base, ['log' => $outside, 'cache' => $base . '/cache'], false);

	expect($result['status'])->toBe('pass')
		->and(is_dir($base . '/cache'))->toBeTrue();
});

test('no repair is offered when only a directory the repair cannot touch is broken', function () {
	$base = doctor_test_directory();
	mkdir($base . '/cache');
	mkdir($base . '/rra');
	$GLOBALS['doctor_test_settings'] = ['path_cactilog' => $base . '/missing/cacti.log'];

	$result = doctor_check_runtime_directories($base);

	expect($result['status'])->toBe('fail')
		->and($result['repairable'])->toBeFalse();
});

test('versioned binary names are recognized and PHP CGI or FPM binaries are not used for -r', function () {
	expect(doctor_binary_execution_refusal('path_rrdtool', '/opt/rrdtool-1.7/bin/rrdtool-1.7', false))->toBe('')
		->and(doctor_binary_execution_refusal('path_php_binary', 'C:/php/php-win.exe', false))->toBe('')
		->and(doctor_binary_execution_refusal('path_php_binary', '/usr/sbin/php-fpm8.2', false))->not->toBe('')
		->and(doctor_binary_execution_refusal('path_php_binary', '/usr/bin/php-cgi', false))->not->toBe('');
});

test('an unknown effective user on Unix is treated as root', function () {
	expect(doctor_effective_user_is_root(null, false))->toBeTrue()
		->and(doctor_effective_user_is_root(0, false))->toBeTrue()
		->and(doctor_effective_user_is_root(1000, false))->toBeFalse()
		->and(doctor_effective_user_is_root(null, true))->toBeFalse();
});

test('database recommendations follow the Cacti utility check for each branch', function () {
	expect(doctor_database_recommended_version('MariaDB', '1.3.0'))->toBe('10.11.0')
		->and(doctor_database_recommended_version('MySQL', '1.3.0'))->toBe('8.4.0')
		->and(doctor_database_recommended_version('MariaDB', '1.2.20'))->toBe('5.6.0')
		->and(doctor_database_recommended_version('MySQL', '1.2.20'))->toBe('5.6.0');
});

test('a database older than the recommendation warns instead of failing', function () {
	$GLOBALS['doctor_test_cells'] = ['SELECT VERSION()' => '5.5.62'];

	$result = doctor_check_database_version();

	expect($result['status'])->toBe('warn')
		->and($result['detail'])->toContain('recommends MySQL 5.6.0');
});

test('an unrecognized database version still fails', function () {
	$GLOBALS['doctor_test_cells'] = ['SELECT VERSION()' => 'unparseable'];

	expect(doctor_check_database_version()['status'])->toBe('fail');
});

test('Net-SNMP is only compared against a version on Cacti 1.3', function () {
	expect(doctor_snmp_recommended_version('1.3.0'))->toBe('5.9.0')
		->and(doctor_snmp_recommended_version('1.2.20'))->toBe('');
});

test('an old Net-SNMP passes on Cacti 1.2 because that branch documents no minimum', function () {
	$directory = doctor_test_directory();
	$GLOBALS['doctor_test_settings'] = [
		'path_snmpget' => doctor_test_executable($directory, 'snmpget', 'echo "NET-SNMP version: 5.4.2"')
	];

	$results = doctor_check_required_binaries(false);

	expect($results[2]['id'])->toBe('binary.snmpget')
		->and($results[2]['status'])->toBe('pass')
		->and($results[2]['detail'])->toContain('Detected version 5.4.2');
});

test('a database schema behind the installed code fails', function () {
	$result = doctor_evaluate_schema_version('1.2.24', '1.2.25');

	expect($result['id'])->toBe('cacti.schema_version')
		->and($result['status'])->toBe('fail')
		->and($result['detail'])->toContain('1.2.24')
		->and($result['detail'])->toContain('install/');
});

test('a database schema matching the code passes, ignoring development build suffixes', function () {
	expect(doctor_evaluate_schema_version('1.2.25', '1.2.25')['status'])->toBe('pass')
		->and(doctor_evaluate_schema_version('1.3.0', '1.3.0.99.1593739325')['status'])->toBe('pass');
});

test('an installation the installer never finished fails', function () {
	$result = doctor_evaluate_schema_version('new_install', '1.2.25');

	expect($result['status'])->toBe('fail')
		->and($result['detail'])->toContain('installer');
});

test('a database schema newer than the code warns', function () {
	expect(doctor_evaluate_schema_version('1.2.26', '1.2.25')['status'])->toBe('warn');
});

test('an unreadable version table fails', function () {
	expect(doctor_evaluate_schema_version('', '1.2.25')['status'])->toBe('fail');
});

test('the schema check reads the version table', function () {
	$GLOBALS['doctor_test_cells'] = ['SELECT cacti FROM version LIMIT 1' => 'new_install'];

	expect(doctor_check_schema_version()['status'])->toBe('fail');
});

test('a poller run longer than the interval fails', function () {
	expect(doctor_evaluate_poller_runtime(310.5, 300)['status'])->toBe('fail')
		->and(doctor_evaluate_poller_runtime(250.0, 300)['status'])->toBe('warn')
		->and(doctor_evaluate_poller_runtime(120.0, 300)['status'])->toBe('pass')
		->and(doctor_evaluate_poller_runtime(0.0, 300)['status'])->toBe('pass');
});

test('the poller runtime comes from the last completed main-poller run', function () {
	$GLOBALS['doctor_test_settings'] = ['poller_interval' => '60'];
	$GLOBALS['doctor_test_cells']    = ['SELECT total_time FROM poller WHERE id = 1' => '75.2'];

	$result = doctor_check_poller_runtime();

	expect($result['id'])->toBe('poller.runtime')
		->and($result['status'])->toBe('fail')
		->and($result['detail'])->toContain('75.2');
});

test('unreadable poller measurements warn instead of reporting zero', function () {
	$GLOBALS['doctor_test_settings'] = ['poller_interval' => '300'];
	$GLOBALS['doctor_test_cells']    = [
		'SELECT total_time FROM poller WHERE id = 1' => false,
		'SELECT COUNT(*) FROM poller_output WHERE time < FROM_UNIXTIME(UNIX_TIMESTAMP() - ?)' => false
	];

	foreach ([doctor_check_poller_runtime(), doctor_check_poller_output()] as $result) {
		expect($result['status'])->toBe('warn')
			->and($result['assessment'])->toBe('not_assessed')
			->and(doctor_format_nagios([$result])['code'])->toBe(1);
	}

	$GLOBALS['doctor_test_cells'] = array_fill_keys(array_keys($GLOBALS['doctor_test_cells']), '0');

	expect(doctor_format_nagios([doctor_check_poller_runtime(), doctor_check_poller_output()])['code'])->toBe(0);
});

test('poller output older than two intervals warns', function () {
	$GLOBALS['doctor_test_settings'] = ['poller_interval' => '300'];
	$GLOBALS['doctor_test_cells']    = ['SELECT COUNT(*) FROM poller_output WHERE time < FROM_UNIXTIME(UNIX_TIMESTAMP() - ?)' => '42'];

	$result = doctor_check_poller_output();

	expect($result['id'])->toBe('poller.output_backlog')
		->and($result['status'])->toBe('warn')
		->and($result['detail'])->toContain('42');
});

test('an empty poller output table passes', function () {
	$GLOBALS['doctor_test_settings'] = ['poller_interval' => '300'];
	$GLOBALS['doctor_test_cells']    = ['SELECT COUNT(*) FROM poller_output WHERE time < FROM_UNIXTIME(UNIX_TIMESTAMP() - ?)' => '0'];

	expect(doctor_check_poller_output()['status'])->toBe('pass');
});

test('an enabled remote poller that stopped reporting fails', function () {
	$now     = 1000000;
	$pollers = [
		['id' => '2', 'name' => 'Edge', 'last_update' => (string) ($now - 60)],
		['id' => '3', 'name' => 'Branch', 'last_update' => (string) ($now - 7200)]
	];

	$result = doctor_evaluate_remote_pollers($pollers, 300, $now);

	expect($result['id'])->toBe('poller.remote')
		->and($result['status'])->toBe('fail')
		->and($result['detail'])->toContain('Branch')
		->and($result['detail'])->not->toContain('Edge');
});

test('a future remote report warns but does not hide a stale peer', function () {
	$pollers = [
		['id' => '2', 'name' => 'Boundary', 'last_update' => '9100'],
		['id' => '3', 'name' => 'Ahead', 'last_update' => '10001']
	];

	$result = doctor_evaluate_remote_pollers($pollers, 300, 10000);
	expect($result['status'])->toBe('warn')
		->and($result['assessment'])->toBe('not_assessed')
		->and($result['detail'])->toContain('Ahead', 'future')
		->and($result['detail'])->not->toContain('Boundary');

	$result = doctor_evaluate_remote_pollers($pollers, 300, 10001);
	expect($result['status'])->toBe('fail')
		->and($result['detail'])->toContain('Boundary')
		->and($result['detail'])->not->toContain('Ahead');

	$pollers[] = ['id' => '4', 'name' => 'Late', 'last_update' => '9099'];
	$result = doctor_evaluate_remote_pollers($pollers, 300, 10000);
	expect($result['status'])->toBe('fail')
		->and($result['assessment'])->toBe('assessed')
		->and($result['detail'])->toContain('Late', 'Ahead');
});

test('no remote pollers passes', function () {
	expect(doctor_evaluate_remote_pollers([], 300, time())['status'])->toBe('pass');
});

test('remote pollers come from enabled poller rows other than the main poller', function () {
	$GLOBALS['doctor_test_settings'] = ['poller_interval' => '300'];
	$GLOBALS['doctor_test_rows']     = [
		"SELECT id, name, UNIX_TIMESTAMP(last_update) AS last_update FROM poller WHERE id > 1 AND disabled = ''" => [
			['id' => '2', 'name' => 'Never', 'last_update' => '0']
		]
	];

	expect(doctor_check_remote_pollers()['status'])->toBe('fail');
});

test('an enabled plugin whose files are missing fails', function () {
	$base = doctor_test_directory();
	mkdir($base . '/plugins/present', 0700, true);
	touch($base . '/plugins/present/setup.php');
	$GLOBALS['doctor_test_rows'] = [
		'SELECT directory FROM plugin_config WHERE status = 1' => [['directory' => 'present'], ['directory' => 'removed']]
	];

	$result = doctor_check_plugin_files($base);

	expect($result['id'])->toBe('cacti.plugin_files')
		->and($result['status'])->toBe('fail')
		->and($result['detail'])->toContain('removed')
		->and($result['detail'])->not->toContain('present');
});

test('enabled plugins with their files present pass', function () {
	$base = doctor_test_directory();
	mkdir($base . '/plugins/present', 0700, true);
	touch($base . '/plugins/present/setup.php');
	$GLOBALS['doctor_test_rows'] = ['SELECT directory FROM plugin_config WHERE status = 1' => [['directory' => 'present']]];

	expect(doctor_check_plugin_files($base)['status'])->toBe('pass');
});

test('Boost that has not flushed within two intervals fails', function () {
	$now = 1000000;

	$result = doctor_evaluate_boost(true, 100, 50000, $now - 7300, 60, $now);

	expect($result['id'])->toBe('poller.boost')
		->and($result['status'])->toBe('fail')
		->and($result['detail'])->toContain('7300')
		->and(doctor_evaluate_boost(true, 100, 50000, $now - 7200, 60, $now)['status'])->toBe('pass');
});

test('Boost backlog above the maximum record count warns', function () {
	$now = 1000000;

	expect(doctor_evaluate_boost(true, 60000, 50000, $now - 600, 60, $now)['status'])->toBe('warn');
});

test('Boost accepts the date string Cacti may store as the last run time', function () {
	$now = strtotime('2026-10-22 12:00:00');

	expect(doctor_evaluate_boost(true, 10, 50000, '2026-10-22 11:30:00', 60, $now)['status'])->toBe('pass');
});

test('disabled Boost passes', function () {
	expect(doctor_evaluate_boost(false, 999999, 1, 0, 60, time())['status'])->toBe('pass');
});

test('an unreadable Boost queue cannot pass or mask a late flush', function () {
	$GLOBALS['doctor_test_settings'] = [
		'boost_rrd_update_enable'   => 'on',
		'boost_rrd_update_interval' => '30',
		'boost_last_run_time'       => (string) (time() - 60)
	];
	$GLOBALS['doctor_test_cells'] = ['SELECT COUNT(*) FROM poller_output_boost' => false];

	$result = doctor_check_boost();

	expect($result['status'])->toBe('warn')
		->and($result['assessment'])->toBe('not_assessed');

	$GLOBALS['doctor_test_settings']['boost_last_run_time'] = (string) (time() - 7200);
	expect(doctor_check_boost()['status'])->toBe('fail');
});

test('accepting a first-run warning cannot hide an unreadable Boost queue', function () {
	$now    = time();
	$policy = [['check_id' => 'poller.boost', 'owner' => 'Ops', 'reason' => 'First flush', 'created' => $now, 'expires' => $now + 3600]];
	$empty  = doctor_evaluate_boost(true, 0, 1000, 0, 30, $now);
	$failed = doctor_evaluate_boost(true, false, 1000, 0, 30, $now);

	expect(doctor_format_nagios(doctor_apply_acceptances([$empty], $now, $policy))['code'])->toBe(0)
		->and($failed['assessment'])->toBe('not_assessed')
		->and(doctor_format_nagios(doctor_apply_acceptances([$failed], $now, $policy))['code'])->toBe(1);
});

test('the Boost check reads Cacti settings and the boost table', function () {
	$GLOBALS['doctor_test_settings'] = [
		'boost_rrd_update_enable'      => 'on',
		'boost_rrd_update_max_records' => '1000',
		'boost_rrd_update_interval'    => '30',
		'boost_last_run_time'          => (string) (time() - 60)
	];
	$GLOBALS['doctor_test_cells'] = ['SELECT COUNT(*) FROM poller_output_boost' => '5000'];

	expect(doctor_check_boost()['status'])->toBe('warn');
});

function doctor_test_rrd_files_sql() {
	return "SELECT local_data_id, data_source_path FROM data_template_data WHERE local_data_id > 0 AND active = 'on' AND data_source_path != '' ORDER BY " . doctor_sample_order('local_data_id', 1700000000) . ' LIMIT 5001';
}

test('an unreadable RRD inventory is distinct from an empty one', function () {
	$rra = doctor_test_directory();
	$GLOBALS['doctor_test_rows'] = [doctor_test_rrd_files_sql() => false];
	$result = doctor_check_rrd_files($rra, 1700000000);

	expect($result['status'])->toBe('warn')
		->and($result['assessment'])->toBe('not_assessed')
		->and(doctor_format_nagios([$result])['code'])->toBe(1);

	$GLOBALS['doctor_test_rows'] = [doctor_test_rrd_files_sql() => []];
	expect(doctor_check_rrd_files($rra, 1700000000)['status'])->toBe('pass');
});

test('active data sources without an RRD file warn with a sample', function () {
	$rra = doctor_test_directory();
	touch($rra . '/present_1.rrd');
	$GLOBALS['doctor_test_rows'] = [
		doctor_test_rrd_files_sql() => [
			['local_data_id' => '1', 'data_source_path' => '<path_rra>/present_1.rrd'],
			['local_data_id' => '2', 'data_source_path' => '<path_rra>/missing_2.rrd']
		]
	];

	$result = doctor_check_rrd_files($rra, 1700000000);

	expect($result['id'])->toBe('filesystem.rrd_files')
		->and($result['status'])->toBe('warn')
		->and($result['detail'])->toContain('1 of 2')
		->and($result['detail'])->toContain('missing_2.rrd')
		->and($result['detail'])->not->toContain('present_1.rrd');
});

test('all RRD files present passes', function () {
	$rra = doctor_test_directory();
	touch($rra . '/present_1.rrd');
	$GLOBALS['doctor_test_rows'] = [
		doctor_test_rrd_files_sql() => [
			['local_data_id' => '1', 'data_source_path' => '<path_rra>/present_1.rrd']
		]
	];

	expect(doctor_check_rrd_files($rra, 1700000000)['status'])->toBe('pass');
});

test('disk space thresholds warn below 10 percent and fail below 2 percent', function () {
	expect(doctor_evaluate_disk_space(50, 100, '/rra')['status'])->toBe('pass')
		->and(doctor_evaluate_disk_space(5, 100, '/rra')['status'])->toBe('warn')
		->and(doctor_evaluate_disk_space(1, 100, '/rra')['status'])->toBe('fail')
		->and(doctor_evaluate_disk_space(false, false, '/rra')['status'])->toBe('warn');
});

test('the disk space check measures the RRA directory', function () {
	$result = doctor_check_disk_space(doctor_test_directory());

	expect($result['id'])->toBe('filesystem.disk_space')
		->and($result['status'])->not->toBe('');
});

test('database and PHP clocks that drift apart warn and then fail', function () {
	expect(doctor_evaluate_clock(1000, 1002)['status'])->toBe('pass')
		->and(doctor_evaluate_clock(1000, 1030)['status'])->toBe('warn')
		->and(doctor_evaluate_clock(1000, 1200)['status'])->toBe('fail')
		->and(doctor_evaluate_clock(false, 1000)['status'])->toBe('warn');
});

test('the clock check compares the database time with PHP', function () {
	$GLOBALS['doctor_test_cells'] = ['SELECT UNIX_TIMESTAMP()' => (string) (time() - 600)];

	$result = doctor_check_clock();

	expect($result['id'])->toBe('database.clock')
		->and($result['status'])->toBe('fail');
});

test('the Spine check is skipped when cmd.php polls', function () {
	$GLOBALS['doctor_test_settings'] = ['poller_type' => '1'];

	expect(doctor_check_spine_config('cacti', 'cactiuser')['status'])->toBe('pass');
});

test('a Spine configuration pointing at another database warns without revealing the password', function () {
	$directory = doctor_test_directory();
	$path      = $directory . '/spine.conf';
	file_put_contents($path, "# comment\nDB_Host  localhost\nDB_Database  other\nDB_User cactiuser\nDB_Pass s3cret\n");
	chmod($path, 0600);
	$GLOBALS['doctor_test_settings'] = ['poller_type' => '2', 'path_spine_config' => $path];

	$result = doctor_check_spine_config('cacti', 'cactiuser');

	expect($result['id'])->toBe('poller.spine_config')
		->and($result['status'])->toBe('warn')
		->and($result['detail'])->toContain('DB_Database')
		->and($result['detail'])->not->toContain('s3cret');
});

test('a matching private Spine configuration passes', function () {
	$directory = doctor_test_directory();
	$path      = $directory . '/spine.conf';
	file_put_contents($path, "DB_Host localhost\nDB_Database cacti\nDB_User cactiuser\nDB_Pass x\n");
	chmod($path, 0600);
	$GLOBALS['doctor_test_settings'] = ['poller_type' => '2', 'path_spine_config' => $path];

	expect(doctor_check_spine_config('cacti', 'cactiuser')['status'])->toBe('pass');
});

test('a world-readable Spine configuration warns because it holds the database password', function () {
	$directory = doctor_test_directory();
	$path      = $directory . '/spine.conf';
	file_put_contents($path, "DB_Database cacti\nDB_User cactiuser\n");
	chmod($path, 0644);
	$GLOBALS['doctor_test_settings'] = ['poller_type' => '2', 'path_spine_config' => $path];

	expect(doctor_check_spine_config('cacti', 'cactiuser')['status'])->toBe('warn');
});

test('an unreadable Spine configuration fails', function () {
	$GLOBALS['doctor_test_settings'] = ['poller_type' => '2', 'path_spine_config' => '/doctor/does-not-exist/spine.conf'];

	expect(doctor_check_spine_config('cacti', 'cactiuser')['status'])->toBe('fail');
});

test('InnoDB settings Cacti flags as errors warn when off', function () {
	$result = doctor_evaluate_innodb(['innodb_file_per_table' => 'OFF', 'innodb_doublewrite' => 'ON']);

	expect($result['id'])->toBe('database.innodb')
		->and($result['status'])->toBe('warn')
		->and($result['detail'])->toContain('innodb_file_per_table');
});

test('newer InnoDB doublewrite modes count as enabled', function () {
	expect(doctor_evaluate_innodb(['innodb_file_per_table' => 'ON', 'innodb_doublewrite' => 'DETECT_AND_RECOVER'])['status'])->toBe('pass')
		->and(doctor_evaluate_innodb(['innodb_file_per_table' => '1', 'innodb_doublewrite' => 'fast'])['status'])->toBe('pass');
});

test('the InnoDB check reads global variables', function () {
	$GLOBALS['doctor_test_rows'] = [
		"SHOW GLOBAL VARIABLES WHERE Variable_name IN ('innodb_file_per_table', 'innodb_doublewrite')" => [
			['Variable_name' => 'innodb_file_per_table', 'Value' => 'ON'],
			['Variable_name' => 'innodb_doublewrite', 'Value' => 'OFF']
		]
	];

	expect(doctor_check_innodb()['status'])->toBe('warn');
});

test('recent log errors warn and name the most frequent message', function () {
	$lines = [
		'2026-10-22 10:00:00 - SYSTEM STATS: Time:1.2',
		'2026-10-22 10:00:01 - CMDPHP ERROR: SNMP timeout on Device[12]',
		'2026-10-22 10:05:01 - CMDPHP ERROR: SNMP timeout on Device[14]',
		'2026-10-22 10:05:02 - DBCALL SQL Error: Table poller_item is full'
	];

	$result = doctor_evaluate_log_lines($lines);

	expect($result['id'])->toBe('logging.recent_errors')
		->and($result['status'])->toBe('warn')
		->and($result['detail'])->toContain('3 of the last 4')
		->and($result['detail'])->toContain('SNMP timeout on Device[#]');
});

test('a log without errors passes', function () {
	expect(doctor_evaluate_log_lines(['2026-10-22 10:00:00 - SYSTEM STATS: Time:1.2'])['status'])->toBe('pass');
});

test('only the tail of the log is read', function () {
	$directory = doctor_test_directory();
	$path      = $directory . '/cacti.log';
	file_put_contents($path, str_repeat("2026-10-22 09:00:00 - CMDPHP ERROR: old\n", 50) . str_repeat("2026-10-22 10:00:00 - SYSTEM STATS: ok\n", 20));

	expect(doctor_read_log_tail($path, 20))->toHaveCount(20)
		->and(doctor_read_log_tail($path, 20)[0])->toContain('STATS');
});

test('check states survive a round trip through the stored setting', function () {
	$results = [
		doctor_result('poller.runtime', 'Poller', 'pass', 'Runtime', 'ok'),
		doctor_result('database.clock', 'Database', 'fail', 'Clock', 'drift')
	];

	expect(doctor_state_decode(doctor_state_encode($results)))->toBe(['poller.runtime' => 'pass', 'database.clock' => 'fail']);
});

test('only status changes are reported, and the first run sets a baseline', function () {
	$results = [
		doctor_result('a', 'Test', 'fail', 'A', 'broke'),
		doctor_result('b', 'Test', 'pass', 'B', 'fine'),
		doctor_result('c', 'Test', 'warn', 'C', 'odd')
	];

	$changes = doctor_state_changes(['a' => 'pass', 'b' => 'pass', 'c' => 'pass'], $results, true);

	expect(array_column($changes, 'id'))->toBe(['a', 'c'])
		->and($changes[0]['from'])->toBe('pass')
		->and($changes[0]['to'])->toBe('fail')
		->and(doctor_state_changes([], $results, true))->toBe([]);
});

test('warning changes are left out unless requested', function () {
	$results = [doctor_result('c', 'Test', 'warn', 'C', 'odd'), doctor_result('d', 'Test', 'pass', 'D', 'recovered')];

	expect(array_column(doctor_state_changes(['c' => 'pass', 'd' => 'fail'], $results, false), 'id'))->toBe(['d']);
});

test('a new check that is not passing counts as a change', function () {
	$results = [doctor_result('new.check', 'Test', 'fail', 'New', 'broken')];

	expect(doctor_state_changes(['other' => 'pass'], $results, false)[0]['from'])->toBe('new');
});

test('the alert names every change and the totals', function () {
	$changes = [['id' => 'a', 'summary' => 'Alpha', 'from' => 'pass', 'to' => 'fail', 'detail' => 'It broke.']];

	$alert = doctor_alert_message($changes, ['pass' => 30, 'warn' => 2, 'fail' => 1], 'cacti01');

	expect($alert['subject'])->toContain('cacti01')
		->and($alert['subject'])->toContain('1 failed')
		->and($alert['body'])->toContain('Alpha: PASS -> FAIL')
		->and($alert['body'])->toContain('It broke.');
});

test('a scheduled run is due once the interval has passed', function () {
	expect(doctor_schedule_due(0, 60, 1000))->toBeTrue()
		->and(doctor_schedule_due(1000, 60, 1000 + 3599))->toBeFalse()
		->and(doctor_schedule_due(1000, 60, 1000 + 3600))->toBeTrue();
});

test('Nagios output reports the worst status with its exit code', function () {
	$results = [
		doctor_result('a', 'Test', 'pass', 'A', ''),
		doctor_result('b', 'Test', 'warn', 'B', ''),
		doctor_result('c', 'Test', 'fail', 'C', '')
	];

	$nagios = doctor_format_nagios($results);

	expect($nagios['code'])->toBe(2)
		->and($nagios['text'])->toStartWith('DOCTOR CRITICAL')
		->and($nagios['text'])->toContain('c')
		->and($nagios['text'])->toContain('| pass=1 warn=1 fail=1')
		->and(doctor_format_nagios([doctor_result('a', 'Test', 'warn', 'A', '')])['code'])->toBe(1)
		->and(doctor_format_nagios([doctor_result('a', 'Test', 'pass', 'A', '')])['text'])->toStartWith('DOCTOR OK');
});

test('Prometheus output exposes one gauge per check and the totals', function () {
	$results = [
		doctor_result('poller.runtime', 'Poller', 'warn', 'Runtime', ''),
		doctor_result('database.clock', 'Database', 'pass', 'Clock', '')
	];

	$text = doctor_format_prometheus($results, 1700000000);

	expect($text)->toContain('# TYPE cacti_doctor_check_status gauge')
		->and($text)->toContain('cacti_doctor_check_status{id="poller.runtime",category="Poller"} 1')
		->and($text)->toContain('cacti_doctor_check_status{id="database.clock",category="Database"} 0')
		->and($text)->toContain('cacti_doctor_checks{status="warn"} 1')
		->and($text)->toContain('cacti_doctor_last_run_timestamp_seconds 1700000000');
});

test('Prometheus output keeps each metric family in one group', function () {
	$results = [doctor_result('a.one', 'Test', 'pass', 'A', ''), doctor_result('a.two', 'Test', 'warn', 'B', '')];
	$names = [];
	foreach (explode("\n", trim(doctor_format_prometheus($results, 1700000000))) as $line) {
		$names[] = preg_replace('/^# (?:HELP|TYPE) (\S+).*$|^([a-z_]+)[{ ].*$/', '$1$2', $line);
	}
	$groups = [];
	foreach ($names as $i => $name) {
		if ($i === 0 || $names[$i - 1] !== $name) {
			$groups[] = $name;
		}
	}
	expect($groups)->toBe(array_values(array_unique($groups)));
});

test('long quoted secrets are redacted rather than emptying the text', function () {
	foreach (['password: "%s"', 'password: "%s', "secret: '%s'\nhost: x"] as $format) {
		$text = doctor_redact(sprintf($format, str_repeat('x', 64000)));
		expect($text)->toStartWith(substr($format, 0, strpos($format, '%s')) . '[redacted]')->not->toContain('xxxx');
	}
});

test('multiline secret keys with values on the following line are redacted in the same chunk', function () {
	$input = implode("\n", [
		'header: ok',
		'password:',
		'  "deployment-credential"',
		'api_key:',
		"  'single-quoted-cred'",
		'token:',
		'"unindented-quoted-cred"',
		'secret=',
		'  "equals-nextline-cred"',
		'passphrase:',
		'  unquoted-nextline-cred',
		'inline_password: "inline-cred"',
		'footer: visible'
	]);
	$redacted = doctor_redact($input);

	expect($redacted)->not->toContain('deployment-credential')
		->and($redacted)->not->toContain('single-quoted-cred')
		->and($redacted)->not->toContain('unindented-quoted-cred')
		->and($redacted)->not->toContain('equals-nextline-cred')
		->and($redacted)->not->toContain('unquoted-nextline-cred')
		->and($redacted)->not->toContain('inline-cred')
		->and($redacted)->toContain('header: ok')
		->and($redacted)->toContain('footer: visible')
		->and($redacted)->toContain('[redacted]');
});

test('redaction withholds the text when a pattern fails', function () {
	$jit = ini_get('pcre.jit');
	$limit = ini_get('pcre.backtrack_limit');
	ini_set('pcre.jit', '0');
	ini_set('pcre.backtrack_limit', '5');
	$text = doctor_redact('password: "' . str_repeat('ab\\"', 50) . '"');
	ini_set('pcre.jit', $jit);
	ini_set('pcre.backtrack_limit', $limit);
	expect($text)->toBe(DOCTOR_REDACTION_FAILED);
});

test('derived categories match the categories checks report', function () {
	$GLOBALS['doctor_test_settings'] = ['poller_type' => '2'];
	foreach (doctor_run_checks() as $result) {
		expect(doctor_check_category($result['id']))->toBe($result['category'], $result['id']);
	}
});

test('secrets are redacted from bundle text', function () {
	$text = doctor_redact("DB_Pass s3cret\n\$database_password = 'hunter2';\nSNMP community=public01 host=1.2.3.4\npassword: abc\ntoken=xyz");

	expect($text)->not->toContain('s3cret')
		->and($text)->not->toContain('hunter2')
		->and($text)->not->toContain('public01')
		->and($text)->not->toContain('abc')
		->and($text)->not->toContain('xyz')
		->and($text)->toContain('host=1.2.3.4');
});

test('redaction covers quoted keys, URL userinfo, and extended secret names', function () {
	$text = doctor_redact(
		'{"api_token":"abcdef123456"}' . "\n" .
		'"password": "p@ssw0rd"' . "\n" .
		'passphrase = longcredvalue' . "\n" .
		'secret: "multi word value"' . "\n" .
		'url=https://dbuser:urluserinfopw1@host/db' . "\n" .
		'host=1.2.3.4'
	);

	expect($text)->not->toContain('abcdef123456')
		->and($text)->not->toContain('p@ssw0rd')
		->and($text)->not->toContain('longcredvalue')
		->and($text)->not->toContain('multi word value')
		->and($text)->not->toContain('urluserinfopw1')
		->and($text)->toContain('[redacted]')
		->and($text)->toContain('host=1.2.3.4');
});

test('quoted redaction preserves delimiters and masks opposite quotes', function () {
	expect(doctor_redact('password="example\'value"; host=localhost'))
		->toBe('password="[redacted]"; host=localhost')
		->and(doctor_redact("password='example\"value'; host=localhost"))
		->toBe("password='[redacted]'; host=localhost");
});

test('URL redaction masks the complete userinfo and preserves URL boundaries', function () {
	expect(doctor_redact('https://user:example@value@example.com/path?q=1#section'))
		->toBe('https://user:[redacted]@example.com/path?q=1#section')
		->and(doctor_redact('https://example.com:443/path@value'))
		->toBe('https://example.com:443/path@value')
		->and(doctor_redact('https://example.com:443?query=value@other'))
		->toBe('https://example.com:443?query=value@other')
		->and(doctor_redact('https://example.com:443#section@other'))
		->toBe('https://example.com:443#section@other');
});

test('quoted redaction masks escaped quotes and truncated values', function () {
	foreach (['"', "'"] as $quote) {
		$prefix = 'password=' . $quote;
		$redacted = $prefix . '[redacted]' . $quote;
		$escaped = 'example' . chr(92) . $quote . 'value';

		expect(doctor_redact($prefix . $escaped . $quote . '; host=localhost'))
			->toBe($redacted . '; host=localhost')
			->and(doctor_redact($prefix . $escaped . "\nhost=localhost"))
			->toBe($redacted . "\nhost=localhost")
			->and(doctor_redact($prefix . 'example' . chr(92)))
			->toBe($redacted)
			->and(doctor_redact($prefix . 'example' . "\r\nhost=localhost"))
			->toBe($redacted . "\r\nhost=localhost");
	}
});

test('YAML quoted redaction masks complete scalars and preserves following fields', function () {
	foreach (["\n", "\r\n"] as $newline) {
		foreach (['"', "'"] as $quote) {
			$prefix = 'password: ' . $quote;
			$suffix = $newline . 'host: localhost';
			$value = 'example' . $newline . $newline . '  value';

			expect(doctor_redact($prefix . $value . $quote . $suffix))
				->toBe($prefix . '[redacted]' . $quote . $suffix);
		}
	}
});

test('YAML single quoted redaction handles doubled quotes and literal backslashes', function () {
	expect(doctor_redact("password: 'example''value'; host=localhost"))
		->toBe("password: '[redacted]'; host=localhost")
		->and(doctor_redact("password: 'example\\'; host=localhost"))
		->toBe("password: '[redacted]'; host=localhost")
		->and(doctor_redact('password: ""; host=localhost'))
		->toBe('password: "[redacted]"; host=localhost');
});

test('support bundles redact multiline YAML across log entries', function () {
	$bundle = doctor_build_bundle([], [], ["password: 'example''part", "  value'", 'host: localhost']);

	expect($bundle)->toContain("password: '[redacted]'\nhost: localhost")
		->not->toContain('example')
		->and($bundle)->not->toContain('part')
		->and($bundle)->not->toContain('value');
});

test('colon delimited log values retain escaped quote redaction', function () {
	foreach (["'", '"'] as $quote) {
		$text = 'password: ' . $quote . 'example' . chr(92) . $quote . 'value' . $quote;

		expect(doctor_redact($text . '; host=localhost'))
			->toBe('password: ' . $quote . '[redacted]' . $quote . '; host=localhost');
	}
});

test('truncated quoted values cannot consume the next log record', function () {
	foreach (["\n", "\r\n"] as $newline) {
		foreach (["'", '"'] as $quote) {
			$prefix = 'password: ' . $quote;
			$bundle = doctor_build_bundle([], [], [$prefix . 'example', $prefix . 'value' . $quote]);
			$text = $prefix . 'example' . $newline . $prefix . 'value' . $quote;
			$redacted = $prefix . '[redacted]' . $quote;

			expect(doctor_redact($text))->toBe($redacted . $newline . $redacted)
				->and(doctor_redact($prefix . 'example' . $newline . '  ' . $prefix . 'value' . $quote))
				->toBe($redacted . $newline . '  ' . $redacted)
				->and($bundle)->toContain($redacted . "\n" . $redacted)
				->and($bundle)->not->toContain('example')
				->and($bundle)->not->toContain('value');
		}
	}
});

test('truncated YAML continuations are redacted up to the next record', function () {
	foreach (["'", '"'] as $quote) {
		$prefix = 'password: ' . $quote;
		$text = $prefix . "example\n  continuation\n" . $prefix . 'value' . $quote;
		$redacted = $prefix . '[redacted]' . $quote;

		expect(doctor_redact($text))->toBe($redacted . "\n" . $redacted);
	}
});

test('the support bundle includes the report, context, and redacted log', function () {
	$results = [doctor_result('poller.runtime', 'Poller', 'warn', 'Runtime', 'slow')];

	$bundle = doctor_build_bundle($results, ['Cacti' => '1.2.30', 'PHP' => '8.2.1'], ['2026-10-22 - ERROR: community=secret01 timeout']);

	expect($bundle)->toContain('Cacti: 1.2.30')
		->and($bundle)->toContain('WARN  [Poller] Runtime - slow')
		->and($bundle)->toContain('ERROR: community=')
		->and($bundle)->not->toContain('secret01');
});

test('the support bundle is written privately and never overwrites a file', function () {
	$path = doctor_test_directory() . '/bundle.txt';

	expect(doctor_write_bundle($path, 'report'))->toBe('')
		->and(file_get_contents($path))->toBe('report')
		->and(fileperms($path) & 0777)->toBe(0600)
		->and(doctor_write_bundle($path, 'again'))->not->toBe('')
		->and(file_get_contents($path))->toBe('report');
});

test('a scheduled run stores state, logs changes, and mails the configured recipients', function () {
	$GLOBALS['doctor_test_log']      = [];
	$GLOBALS['doctor_test_mail']     = [];
	$GLOBALS['doctor_test_settings'] = [
		'doctor_state'        => 'poller.remote=pass',
		'doctor_alert_emails' => 'ops@example.com'
	];
	$GLOBALS['doctor_test_settings']['doctor_alert_pending'] = '';
	$results = [doctor_result('poller.remote', 'Poller', 'fail', 'Remote pollers', 'Branch stopped reporting.')];
	$GLOBALS['doctor_schedule_lock_held'] = true;

	$changes = doctor_run_scheduled($results, 1700000000);

	expect($changes)->toHaveCount(1)
		->and($GLOBALS['doctor_test_settings']['doctor_state'])->toBe('poller.remote=fail')
		->and($GLOBALS['doctor_test_settings']['doctor_last_run'])->toBe('1700000000')
		->and(implode("\n", $GLOBALS['doctor_test_log']))->toContain('poller.remote')
		->and(doctor_alert_pending()['events']['poller.remote'][1])->toBe('fail');
	unset($GLOBALS['doctor_schedule_lock_held']);
});

test('a scheduled run without changes sends nothing', function () {
	$GLOBALS['doctor_test_mail']     = [];
	$GLOBALS['doctor_test_settings'] = ['doctor_state' => 'a=pass', 'doctor_alert_emails' => 'ops@example.com'];
	$GLOBALS['doctor_schedule_lock_held'] = true;

	doctor_run_scheduled([doctor_result('a', 'Test', 'pass', 'A', '')], 1700000000);

	expect($GLOBALS['doctor_test_mail'])->toBe([]);
	unset($GLOBALS['doctor_schedule_lock_held']);
});

test('supervised process preserves a successful exit code after output closes', function () {
	$result = doctor_process([PHP_BINARY, '-r', 'fwrite(STDOUT, "done"); exit(0);'], 5);
	expect($result['code'])->toBe(0)
		->and($result['stdout'])->toBe('done')
		->and($result['error'])->toBe('');
});

test('scheduled freshness reports missing and recent completions distinctly', function () {
	$GLOBALS['doctor_test_settings'] = ['doctor_schedule_enabled' => 'on', 'doctor_schedule_interval' => '60'];
	$missing = doctor_check_schedule(time());
	expect($missing['status'])->toBe('warn')->and($missing['assessment'])->toBe('not_assessed');
	$GLOBALS['doctor_test_settings']['doctor_last_completed'] = (string) time();
	$recent = doctor_check_schedule(time());
	expect($recent['status'])->toBe('pass')->and($recent['detail'])->toContain('does not mean all checks passed');
});

test('a mass status change fits the settings column and every change is still reported', function () {
	$results = [];
	$state = [];
	for ($i = 0; $i < 50; $i++) {
		$id = sprintf('database.long_check_identifier_%02d', $i);
		$results[] = doctor_result($id, 'Database health', $i < 5 ? 'fail' : 'warn', 'Check', '');
		$state[] = $id . '=pass';
	}
	$GLOBALS['doctor_test_settings'] = ['doctor_state' => implode(',', $state), 'doctor_alert_emails' => 'ops@example.com', 'doctor_alert_warnings' => 'on', 'doctor_alert_pending' => ''];
	$GLOBALS['doctor_test_mail'] = [];
	$GLOBALS['doctor_schedule_lock_held'] = true;
	doctor_run_scheduled($results, 1700000000);
	$stored = $GLOBALS['doctor_test_settings']['doctor_alert_pending'];
	$pending = doctor_alert_pending();
	doctor_retry_alerts(1700000000);
	unset($GLOBALS['doctor_schedule_lock_held']);
	expect(strlen($stored))->toBeLessThanOrEqual(2048)
		->and(count($pending['events']) + $pending['omitted'])->toBe(50)
		->and($pending['events'])->toHaveKey('database.long_check_identifier_04')
		->and($GLOBALS['doctor_test_mail'][0]['subject'])->toContain('50')
		->and($GLOBALS['doctor_test_mail'][0]['body'])->toContain($pending['omitted'] . ' further status changes are not listed');
});

test('failed alert delivery retains transitions for a bounded retry', function () {
	$GLOBALS['doctor_test_settings'] = [
		'doctor_state' => 'runtime.disk=pass',
		'doctor_alert_emails' => 'ops@example.com',
		'doctor_alert_pending' => ''
	];
	$GLOBALS['doctor_test_mail'] = [];
	$GLOBALS['doctor_test_mail_failure'] = 'temporary failure';
	$GLOBALS['doctor_test_settings']['doctor_alert_pending'] = json_encode(['events' => ['runtime.disk' => ['pass', 'fail', 1700000000]], 'attempts' => 1, 'next' => 1700000300]);
	$GLOBALS['doctor_schedule_lock_held'] = true;
	$GLOBALS['doctor_test_log'] = [];
	doctor_retry_alerts(1700000300);
	$pending = doctor_alert_pending();
	expect($GLOBALS['doctor_test_mail'])->toHaveCount(1)
		->and($pending['attempts'])->toBe(2)
		->and($pending['next'])->toBe(1700001200)
		->and($pending['events'])->toHaveKey('runtime.disk')
		->and(implode("\n", $GLOBALS['doctor_test_log']))->not->toContain('temporary failure');
	unset($GLOBALS['doctor_schedule_lock_held'], $GLOBALS['doctor_test_mail_failure']);
});

test('the poller hook starts a background run only when scheduling is on and a run is due', function () {
	global $config;

	$config['base_path'] = '/var/www/cacti';
	$directory           = doctor_test_directory();
	$php                 = doctor_test_executable($directory, 'php', 'exit 0');

	$GLOBALS['doctor_test_spawned']  = [];
	$GLOBALS['doctor_test_settings'] = ['doctor_schedule_enabled' => '', 'path_php_binary' => $php];
	doctor_poller_bottom();
	expect($GLOBALS['doctor_test_spawned'])->toBe([]);

	$GLOBALS['doctor_test_settings'] = ['doctor_schedule_enabled' => 'on', 'doctor_schedule_interval' => '60', 'doctor_last_run' => (string) time(), 'path_php_binary' => $php];
	doctor_poller_bottom();
	expect($GLOBALS['doctor_test_spawned'])->toBe([]);

	$GLOBALS['doctor_test_settings']['doctor_last_run'] = (string) (time() - 7200);
	doctor_poller_bottom();
	expect($GLOBALS['doctor_test_spawned'])->toHaveCount(1)
		->and($GLOBALS['doctor_test_spawned'][0])->toContain('/var/www/cacti/plugins/doctor/cli/doctor.php')
		->and($GLOBALS['doctor_test_spawned'][0])->toContain('--scheduled')
		->and((int) $GLOBALS['doctor_test_settings']['doctor_last_run'])->toBeGreaterThan(time() - 60);
});

test('the poller hook keeps the requested cadence instead of slipping a polling cycle', function () {
	global $config;

	$config['base_path'] = '/var/www/cacti';
	$php = doctor_test_executable(doctor_test_directory(), 'php', 'exit 0');
	$now = time();
	// 15-minute schedule, 5-minute poller: the next slot opens 750 seconds after the last start.
	$base = ['doctor_schedule_enabled' => 'on', 'doctor_schedule_interval' => '15', 'poller_interval' => '300', 'path_php_binary' => $php];

	$GLOBALS['doctor_test_spawned']  = [];
	$GLOBALS['doctor_test_settings'] = $base + ['doctor_last_started' => (string) ($now - 600), 'doctor_last_completed' => (string) ($now - 580), 'doctor_last_launch' => (string) ($now - 600)];
	doctor_poller_bottom();
	expect($GLOBALS['doctor_test_spawned'])->toBe([]);

	// The completion stamp includes run time; it must not push the slot to the next poll.
	$GLOBALS['doctor_test_settings'] = $base + ['doctor_last_started' => (string) ($now - 900), 'doctor_last_completed' => (string) ($now - 880), 'doctor_last_launch' => (string) ($now - 900)];
	doctor_poller_bottom();
	expect($GLOBALS['doctor_test_spawned'])->toHaveCount(1)
		->and($GLOBALS['doctor_test_settings']['doctor_schedule_failures'])->toBe('0');
});

test('the poller hook backs off after incomplete runs', function () {
	global $config;

	$config['base_path'] = '/var/www/cacti';
	$php = doctor_test_executable(doctor_test_directory(), 'php', 'exit 0');
	$now = time();
	$base = ['doctor_schedule_enabled' => 'on', 'doctor_schedule_interval' => '1440', 'poller_interval' => '300', 'path_php_binary' => $php, 'doctor_last_completed' => (string) ($now - 90000)];

	// Third consecutive failure: wait 5 * 2^2 = 20 minutes, not every polling cycle.
	$GLOBALS['doctor_test_spawned']  = [];
	$GLOBALS['doctor_test_settings'] = $base + ['doctor_last_started' => (string) ($now - 900), 'doctor_last_launch' => (string) ($now - 900), 'doctor_schedule_failures' => '2'];
	doctor_poller_bottom();
	expect($GLOBALS['doctor_test_spawned'])->toBe([]);

	$GLOBALS['doctor_test_settings']['doctor_last_started'] = (string) ($now - 1200);
	$GLOBALS['doctor_test_settings']['doctor_last_launch'] = (string) ($now - 1200);
	doctor_poller_bottom();
	expect($GLOBALS['doctor_test_spawned'])->toHaveCount(1)
		->and($GLOBALS['doctor_test_settings']['doctor_schedule_failures'])->toBe('3');
});

test('an alert retry launch does not move or fail the check schedule', function () {
	global $config;

	$config['base_path'] = '/var/www/cacti';
	$php = doctor_test_executable(doctor_test_directory(), 'php', 'exit 0');
	$now = time();
	$GLOBALS['doctor_test_spawned']  = [];
	$GLOBALS['doctor_test_settings'] = ['doctor_schedule_enabled' => 'on', 'doctor_schedule_interval' => '60', 'poller_interval' => '300', 'path_php_binary' => $php,
		'doctor_alert_emails' => 'ops@example.com', 'doctor_last_started' => (string) ($now - 600), 'doctor_last_completed' => (string) ($now - 580), 'doctor_last_launch' => (string) ($now - 600),
		'doctor_alert_pending' => json_encode(['events' => ['poller.freshness' => ['pass', 'fail', $now - 600]], 'attempts' => 1, 'next' => $now - 1])];
	doctor_poller_bottom();
	expect($GLOBALS['doctor_test_spawned'])->toHaveCount(1)
		->and($GLOBALS['doctor_test_settings']['doctor_last_launch'])->toBe((string) ($now - 600))
		->and($GLOBALS['doctor_test_settings']['doctor_last_alert_launch'])->toBe((string) $now)
		->and(isset($GLOBALS['doctor_test_settings']['doctor_schedule_failures']))->toBeFalse()
		->and($GLOBALS['doctor_test_spawned'][0])->toContain('--alerts-only');
});

test('a refused alert-only retry throttles logging without moving the check schedule', function () {
	$now = time();
	$GLOBALS['doctor_test_spawned'] = [];
	$GLOBALS['doctor_test_log'] = [];
	$GLOBALS['doctor_test_settings'] = [
		'doctor_schedule_enabled' => 'on', 'doctor_schedule_interval' => '60', 'poller_interval' => '300',
		'path_php_binary' => '/tmp/payload', 'doctor_alert_emails' => 'ops@example.com',
		'doctor_last_started' => (string) ($now - 600), 'doctor_last_completed' => (string) ($now - 580),
		'doctor_last_launch' => (string) ($now - 600),
		'doctor_alert_pending' => json_encode(['events' => ['poller.freshness' => ['pass', 'fail', $now - 600]], 'attempts' => 1, 'next' => $now - 1]),
	];

	doctor_poller_bottom();
	doctor_poller_bottom();

	expect($GLOBALS['doctor_test_spawned'])->toBe([])
		->and(array_filter($GLOBALS['doctor_test_log'], function ($line) { return strpos($line, 'scheduled checks skipped') !== false; }))->toHaveCount(1)
		->and($GLOBALS['doctor_test_settings']['doctor_last_launch'])->toBe((string) ($now - 600))
		->and((int) $GLOBALS['doctor_test_settings']['doctor_last_alert_launch'])->toBeGreaterThanOrEqual($now)
		->and(isset($GLOBALS['doctor_test_settings']['doctor_schedule_failures']))->toBeFalse();
});

test('the cadence ignores the completion-time doctor_last_run once launches are recorded', function () {
	global $config;

	$config['base_path'] = '/var/www/cacti';
	$php = doctor_test_executable(doctor_test_directory(), 'php', 'exit 0');
	$now = time();
	$GLOBALS['doctor_test_spawned']  = [];
	// 15-minute schedule, 60-second poller, 100-second run: due 870 s after the start.
	$GLOBALS['doctor_test_settings'] = ['doctor_schedule_enabled' => 'on', 'doctor_schedule_interval' => '15', 'poller_interval' => '60', 'path_php_binary' => $php,
		'doctor_last_launch' => (string) ($now - 900), 'doctor_last_started' => (string) ($now - 900), 'doctor_last_completed' => (string) ($now - 800), 'doctor_last_run' => (string) ($now - 800)];
	doctor_poller_bottom();
	expect($GLOBALS['doctor_test_spawned'])->toHaveCount(1)->and($GLOBALS['doctor_test_spawned'][0])->not->toContain('--alerts-only');
});

test('scheduled freshness allows one polling cycle beyond the interval', function () {
	$now = time();
	$GLOBALS['doctor_test_settings'] = ['doctor_schedule_enabled' => 'on', 'doctor_schedule_interval' => '15', 'poller_interval' => '300', 'doctor_last_started' => (string) ($now - 1250), 'doctor_last_completed' => (string) ($now - 1230)];
	expect(doctor_check_schedule($now)['status'])->toBe('pass');
	$GLOBALS['doctor_test_settings']['doctor_last_completed'] = (string) ($now - 1381);
	expect(doctor_check_schedule($now)['status'])->toBe('warn');
});

test('settings writes respect the smaller column on Cacti releases before 1.2.26', function () {
	$thrown = false;
	try {
		doctor_store_setting('doctor_test', str_repeat('x', 2049));
	} catch (RuntimeException $error) {
		$thrown = true;
	}
	expect(doctor_setting_value_limit())->toBe(2048)->and($thrown)->toBeTrue();
});

test('the poller hook will not launch a misnamed PHP binary', function () {
	$GLOBALS['doctor_test_spawned']  = [];
	$GLOBALS['doctor_test_settings'] = ['doctor_schedule_enabled' => 'on', 'path_php_binary' => '/tmp/payload'];

	doctor_poller_bottom();

	expect($GLOBALS['doctor_test_spawned'])->toBe([]);
});

test('a refused launch is throttled instead of logged every poller cycle', function () {
	$GLOBALS['doctor_test_spawned']  = [];
	$GLOBALS['doctor_test_log']      = [];
	$GLOBALS['doctor_test_settings'] = ['doctor_schedule_enabled' => 'on', 'path_php_binary' => '/tmp/payload'];

	doctor_poller_bottom();
	doctor_poller_bottom();

	expect($GLOBALS['doctor_test_spawned'])->toBe([])
		->and(array_filter($GLOBALS['doctor_test_log'], function ($line) { return strpos($line, 'scheduled checks skipped') !== false; }))->toHaveCount(1)
		->and((int) $GLOBALS['doctor_test_settings']['doctor_last_launch'])->toBeGreaterThan(time() - 60);
});

test('an unreadable Cacti log is not assessed rather than passing', function () {
	$GLOBALS['doctor_test_settings'] = ['path_cactilog' => doctor_test_directory() . '/missing.log'];

	$result = doctor_check_recent_log_errors();

	expect($result['status'])->toBe('warn')->and($result['assessment'])->toBe('not_assessed');
});

test('a log that cannot be opened is distinguished from an empty one', function () {
	$dir = doctor_test_directory();
	file_put_contents($dir . '/empty.log', '');

	expect(doctor_read_log_tail($dir . '/missing.log'))->toBeNull()
		->and(doctor_read_log_tail($dir . '/empty.log'))->toBe([]);
});

test('Prometheus samples are grouped by metric family', function () {
	$results = [
		doctor_result('poller.runtime', 'Poller', 'warn', 'Runtime', ''),
		doctor_result('database.clock', 'Database', 'pass', 'Clock', '')
	];

	$names = [];
	foreach (explode("\n", doctor_format_prometheus($results, 1700000000)) as $line) {
		if ($line !== '' && $line[0] !== '#') {
			$names[] = preg_replace('/[{ ].*/', '', $line);
		}
	}

	// Each family must be contiguous: collapsing consecutive duplicates must not repeat a name.
	$sequence = [];
	foreach ($names as $name) {
		if (end($sequence) !== $name) {
			$sequence[] = $name;
		}
	}
	expect($sequence)->toBe(array_values(array_unique($names)));

	expect(array_values(array_unique($names)))->toBe(['cacti_doctor_check_status', 'cacti_doctor_check_observed_status', 'cacti_doctor_check_accepted', 'cacti_doctor_checks', 'cacti_doctor_last_run_timestamp_seconds'])
		->and(doctor_format_prometheus($results, 0))->toMatch('/TYPE cacti_doctor_check_observed_status gauge\ncacti_doctor_check_observed_status/');
});

test('down devices warn and are listed oldest first', function () {
	$offenders = [
		['description' => 'Core router', 'hostname' => '10.0.0.1', 'failed' => '1700000000', 'status_last_error' => 'SNMP timeout'],
		['description' => 'Edge switch', 'hostname' => '10.0.0.2', 'failed' => '1700003600', 'status_last_error' => '']
	];

	$result = doctor_evaluate_devices(['total' => '40', 'down' => '2', 'recovering' => '1'], $offenders);

	expect($result['id'])->toBe('devices.health')
		->and($result['status'])->toBe('warn')
		->and($result['detail'])->toContain('2 of 40')
		->and($result['detail'])->toContain('1 recovering')
		->and($result['detail'])->toContain('Core router (10.0.0.1)')
		->and($result['detail'])->toContain('SNMP timeout');
});

test('more than half of the devices down fails as a wider outage', function () {
	expect(doctor_evaluate_devices(['total' => '10', 'down' => '6', 'recovering' => '0'], [])['status'])->toBe('fail')
		->and(doctor_evaluate_devices(['total' => '2', 'down' => '2', 'recovering' => '0'], [])['status'])->toBe('warn');
});

test('all devices up or none configured passes', function () {
	expect(doctor_evaluate_devices(['total' => '40', 'down' => '0', 'recovering' => '0'], [])['status'])->toBe('pass')
		->and(doctor_evaluate_devices(['total' => '0', 'down' => null, 'recovering' => null], [])['status'])->toBe('pass');
});

test('the device check counts only enabled devices that are not deleted', function () {
	$GLOBALS['doctor_test_rows'] = [
		"SELECT COUNT(*) AS total, SUM(status = 1) AS down, SUM(status = 2) AS recovering FROM host WHERE disabled = '' AND deleted = ''" => [
			['total' => '3', 'down' => '1', 'recovering' => '0']
		],
		"SELECT description, hostname, UNIX_TIMESTAMP(status_fail_date) AS failed, status_last_error FROM host WHERE disabled = '' AND deleted = '' AND status = 1 ORDER BY COALESCE(UNIX_TIMESTAMP(status_fail_date), 0) <= 0, status_fail_date, id LIMIT 3" => [
			['description' => 'Printer', 'hostname' => 'printer01', 'failed' => '0', 'status_last_error' => '']
		]
	];

	$result = doctor_check_devices();

	expect($result['status'])->toBe('warn')
		->and($result['detail'])->toContain('Printer (printer01)');
});

test('a failed device count query does not pass as an empty installation', function () {
	$GLOBALS['doctor_test_rows'] = [];

	$result = doctor_check_devices();

	expect($result['status'])->toBe('warn')
		->and($result['detail'])->toContain('could not read');
});

test('a failed offender query is reported instead of silently omitted', function () {
	$result = doctor_evaluate_devices(['total' => '5', 'down' => '1', 'recovering' => '0'], false);

	expect($result['status'])->toBe('warn')
		->and($result['detail'])->toContain('could not be listed');
});

test('thresholds come from settings and fall back to the default when unset or invalid', function () {
	$GLOBALS['doctor_test_settings'] = ['doctor_disk_warn_percent' => '20', 'doctor_clock_fail_seconds' => 'abc', 'doctor_log_warn_mb' => '0'];

	expect(doctor_threshold('doctor_disk_warn_percent', 10))->toBe(20.0)
		->and(doctor_threshold('doctor_clock_fail_seconds', 60))->toBe(60.0)
		->and(doctor_threshold('doctor_log_warn_mb', 100))->toBe(100.0)
		->and(doctor_threshold('doctor_poller_warn_percent', 80))->toBe(80.0);
});

test('evaluators honour custom thresholds', function () {
	expect(doctor_evaluate_poller_runtime(200.0, 300, 60)['status'])->toBe('warn')
		->and(doctor_evaluate_poller_runtime(200.0, 300)['status'])->toBe('pass')
		->and(doctor_evaluate_disk_space(15, 100, '/rra', 20, 5)['status'])->toBe('warn')
		->and(doctor_evaluate_disk_space(4, 100, '/rra', 20, 5)['status'])->toBe('fail')
		->and(doctor_evaluate_clock(1000, 1003, 2, 10)['status'])->toBe('warn')
		->and(doctor_evaluate_clock(1000, 1020, 2, 10)['status'])->toBe('fail');
});

test('the poller runtime check reads its warning threshold from settings', function () {
	$GLOBALS['doctor_test_settings'] = ['poller_interval' => '300', 'doctor_poller_warn_percent' => '50'];
	$GLOBALS['doctor_test_cells']    = ['SELECT total_time FROM poller WHERE id = 1' => '160'];

	expect(doctor_check_poller_runtime()['status'])->toBe('warn');
});

test('the log size warning reads its threshold from settings', function () {
	$directory = doctor_test_directory();
	$path      = $directory . '/cacti.log';
	file_put_contents($path, str_repeat('x', 2 * 1048576));
	$GLOBALS['doctor_test_settings'] = ['path_cactilog' => $path, 'doctor_log_warn_mb' => '1'];

	expect(doctor_check_cacti_log()['status'])->toBe('warn');
});

test('the settings tab renders through Cacti translation formatting', function () {
	global $tabs, $settings;

	require_once dirname(__DIR__) . '/setup.php';
	$tabs     = [];
	$settings = [];

	doctor_config_settings();

	expect($tabs)->toHaveKey('doctor')
		->and($settings['doctor'])->toHaveKey('doctor_log_warn_mb')
		->and($settings['doctor']['doctor_poller_warn_percent']['default'])->toBe('80');
});


test('PHP compatibility follows the installed Cacti manifest on the 1.2 branch', function () {
	$base = doctor_test_directory();
	file_put_contents($base . '/composer.json', '{"require":{"php":">=8.2"},"config":{"platform":{"php":"5.4"}}}');
	$result = doctor_check_php_version('8.1.34', $base, '1.2.32');
	expect($result['id'])->toBe('php.version')
		->and($result['summary'])->toBe('PHP compatibility with installed Cacti')
		->and($result['status'])->toBe('fail')
		->and($result['detail'])->toContain('installed Cacti 1.2.32', 'PHP >= 8.2.0', 'installed Cacti composer.json')
		->and(doctor_check_php_version('8.2.0', $base, '1.2.32')['status'])->toBe('pass');
});

test('unavailable or unrecognized Cacti PHP requirements warn rather than assuming compatibility', function ($manifest) {
	$base = doctor_test_directory();
	file_put_contents($base . '/composer.json', $manifest);
	$result = doctor_check_php_version('8.4.25', $base, '1.2.31');
	expect($result['status'])->toBe('warn')
		->and($result['detail'])->toContain('Could not establish');
})->with(['invalid json', '{}', '{"require":[]}', '{"require":{"php":[]}}', '{"require":{"php":"^8.2 || ^8.3"}}']);

test('a missing manifest only uses documented legacy Cacti requirements', function () {
	$base = doctor_test_directory();
	expect(doctor_check_php_version('5.3.29', $base, '1.2.20')['status'])->toBe('fail')
		->and(doctor_check_php_version('5.4.0', $base, '1.2.20')['status'])->toBe('pass')
		->and(doctor_check_php_version('8.4.25', $base, '1.2.31')['status'])->toBe('warn')
		->and(doctor_check_php_version('8.4.25', $base, '1.2.32')['status'])->toBe('warn')
		->and(doctor_check_php_version('8.4.25', $base, 'unknown')['status'])->toBe('warn')
		->and(doctor_check_php_version('8.4.25', $base, '1.3.0-dev')['status'])->toBe('warn');
});

test('PHP CLI uses the same Cacti requirement as the current runtime', function () {
	$base = doctor_test_directory();
	file_put_contents($base . '/composer.json', '{"require":{"php":">=8.2"}}');
	$GLOBALS['doctor_test_settings'] = ['path_php_binary' => doctor_test_executable($base, 'php', 'echo "PHP 8.1.34 (cli)"')];
	$result = doctor_check_required_binaries(false, $base, '1.2.32')[0];
	expect($result['id'])->toBe('binary.php_binary')
		->and($result['status'])->toBe('fail')
		->and($result['detail'])->toContain('PHP >= 8.2.0', 'installed Cacti 1.2.32');
});

test('PHP security support explains branch lifetime and does not certify patch freshness', function () {
	$result = doctor_check_php_security_baseline('8.4.0', '2026-11-08');
	expect($result['id'])->toBe('php.security_baseline')
		->and($result['summary'])->toBe('PHP upstream security support')
		->and($result['status'])->toBe('pass')
		->and($result['detail'])->toContain('through 2028-12-31', 'not whether this patch release is up to date', 'OS vendor backports', 'Cacti compatibility is checked separately');
});

test('PHP security support expires after the published final day', function () {
	expect(doctor_check_php_security_baseline('8.2.30', '2026-12-31')['status'])->toBe('pass')
		->and(doctor_check_php_security_baseline('8.2.30', '2027-01-01')['status'])->toBe('warn')
		->and(doctor_check_php_security_baseline('8.1.34', '2026-11-08')['detail'])->toContain('support ended 2025-12-31');
});

test('unknown and prerelease PHP branches are not declared security supported', function ($version) {
	expect(doctor_check_php_security_baseline($version, '2026-11-08')['status'])->toBe('warn');
})->with(['8.6.0', '9.0.0', '8.5.0RC1', '8.5.0-dev', 'unknown']);


test('PHP CLI preserves prerelease suffixes when checking Cacti compatibility', function () {
	$base = doctor_test_directory();
	file_put_contents($base . '/composer.json', '{"require":{"php":"^8.3"}}');
	$GLOBALS['doctor_test_settings'] = ['path_php_binary' => doctor_test_executable($base, 'php', 'echo "PHP 8.3.0RC1 (cli)"')];
	$result = doctor_check_required_binaries(false, $base, '1.3.0-dev')[0];
	expect($result['status'])->toBe('fail')
		->and($result['detail'])->toContain('8.3.0RC1');
});
