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
require_once dirname(__DIR__) . '/setup.php';
require_once dirname(__DIR__) . '/doctor_functions.php';
require_once dirname(__DIR__) . '/doctor_access.php';

if (!class_exists('DoctorTestCascRegistrar')) {
	class DoctorTestCascRegistrar {
		/** @var array<int,array<string,mixed>> */
		public $registered = [];

		public function register($provider) {
			$this->registered[] = $provider;
		}
	}
}

/** Set up Cacti's plugin directory and installation metadata for lifecycle tests. */
function doctor_test_installed_plugin() {
	$base = doctor_test_directory();
	mkdir($base . '/plugins/doctor', 0700, true);
	copy(dirname(__DIR__) . '/INFO', $base . '/plugins/doctor/INFO');
	$GLOBALS['config'] = ['base_path' => $base];
	$GLOBALS['doctor_test_install_root'] = $base;
	$db = $GLOBALS['doctor_test_pdo'];
	$db->exec('CREATE TABLE plugin_config (directory TEXT PRIMARY KEY, version TEXT, status INTEGER)');
	$db->exec("INSERT INTO plugin_config VALUES ('doctor', '0.6.1', 1)");
	$db->exec('CREATE TABLE plugin_hooks (name TEXT, hook TEXT, `function` TEXT, file TEXT, status INTEGER, PRIMARY KEY(name, hook))');
	$GLOBALS['doctor_test_install'] = $db;
	$GLOBALS['doctor_test_version_replications'] = 0;
}

beforeEach(function () {
	$_SESSION = ['sess_user_id' => 7];
	$GLOBALS['doctor_test_realms'] = [
		'doctor.php'          => 20,
		'doctor_operator.php' => 21,
		'doctor_view.php'     => 22
	];
	$GLOBALS['doctor_test_grants']             = [120, 15];
	$GLOBALS['doctor_test_settings']           = [];
	$GLOBALS['doctor_test_hook_registrations'] = [];
	$GLOBALS['doctor_test_registrations']      = [];
	$GLOBALS['config']                         = ['base_path' => dirname(dirname(dirname(__DIR__)))];
	doctor_test_workflow_database();
});

afterEach(function () {
	if (isset($GLOBALS['doctor_test_install_root'])) {
		$base = $GLOBALS['doctor_test_install_root'];
		unlink($base . '/plugins/doctor/INFO');
		rmdir($base . '/plugins/doctor');
		rmdir($base . '/plugins');
		rmdir($base);
	}
	unset(
		$GLOBALS['doctor_test_install_root'],
		$GLOBALS['doctor_test_install'],
		$GLOBALS['doctor_test_version_replications'],
		$GLOBALS['doctor_test_skip_hook'],
		$GLOBALS['doctor_test_workflow_failure'],
		$GLOBALS['doctor_test_pdo'],
		$GLOBALS['doctor_test_settings_write_fail'],
		$GLOBALS['doctor_test_settings_persisted']
	);
	$_SESSION = [];
	$GLOBALS['doctor_test_grants'] = [];
});

test('doctor_setup_hooks registers all 8 hooks including CaSC and API decoupled hooks', function () {
	doctor_setup_hooks(true);

	expect($GLOBALS['doctor_test_hook_registrations'])->toHaveCount(8)
		->and($GLOBALS['doctor_test_hook_registrations'])->toContain([
			'doctor', 'casc_register_providers', 'doctor_casc_register_providers', 'setup.php', true
		])
		->and($GLOBALS['doctor_test_hook_registrations'])->toContain([
			'doctor', 'api_register_resources', 'doctor_api_register_resources', 'setup.php', true
		]);
});

test('doctor_casc_register_providers returns a plain-array provider and supports registrar objects and arrays', function () {
	$direct = doctor_casc_register_providers();
	expect($direct['slug'])->toBe('doctor')
		->and($direct['schemaVersion'])->toBe('1.0')
		->and($direct['export'])->toBe('doctor_casc_export')
		->and($direct['validate'])->toBe('doctor_casc_validate')
		->and($direct['plan'])->toBe('doctor_casc_plan')
		->and($direct['apply'])->toBe('doctor_casc_apply')
		->and($direct['describeSchema'])->toBe('doctor_casc_describe_schema')
		->and($direct['schema']['schemaFile'])->toBe('schema/doctor.schema.yaml')
		->and(is_callable($direct['export']))->toBeTrue()
		->and(is_callable($direct['validate']))->toBeTrue()
		->and(is_callable($direct['plan']))->toBeTrue()
		->and(is_callable($direct['apply']))->toBeTrue()
		->and(is_callable($direct['describeSchema']))->toBeTrue();

	$registrar = new DoctorTestCascRegistrar();
	$returned  = doctor_casc_register_providers($registrar);
	expect($returned['slug'])->toBe('doctor')
		->and($registrar->registered)->toHaveCount(1)
		->and($registrar->registered[0]['slug'])->toBe('doctor');

	$collected = doctor_casc_register_providers([]);
	expect($collected)->toHaveKey('doctor')
		->and($collected['doctor']['slug'])->toBe('doctor');
});

test('CaSC export, validate, plan, and apply manage config settings while rejecting runtime state', function () {
	$GLOBALS['doctor_test_settings'] = [
		'doctor_schedule_enabled'  => 'on',
		'doctor_schedule_interval' => '360',
		'doctor_state'             => 'database.connection=pass',
		'doctor_hooks_version'     => '0.6.1'
	];

	$exported = doctor_casc_export();
	expect($exported['schemaVersion'])->toBe('1.0')
		->and($exported['config']['doctor_schedule_enabled'])->toBe('on')
		->and($exported['config']['doctor_schedule_interval'])->toBe('360')
		->and($exported['config']['doctor_poller_warn_percent'])->toBe('80')
		->and($exported['config'])->not->toHaveKey('doctor_state')
		->and($exported['config'])->not->toHaveKey('doctor_hooks_version');

	// Reject non-arrays, unknown keys, state keys, bad types, and inconsistent thresholds.
	expect(doctor_casc_validate('invalid'))->not->toBe([])
		->and(doctor_casc_validate(['config' => 'not-array']))->not->toBe([])
		->and(doctor_casc_validate(['doctor_state' => 'x']))->not->toBe([])
		->and(doctor_casc_validate(['unknown_key' => '1']))->not->toBe([])
		->and(doctor_casc_validate(['doctor_schedule_interval' => '999']))->not->toBe([])
		->and(doctor_casc_validate(['doctor_schedule_enabled' => 'maybe']))->not->toBe([])
		->and(doctor_casc_validate(['doctor_alert_emails' => "bad\nheader"]))->not->toBe([])
		->and(doctor_casc_validate(['doctor_poller_warn_percent' => 150]))->not->toBe([])
		->and(doctor_casc_validate(['doctor_poller_warn_percent' => 'abc']))->not->toBe([])
		->and(doctor_casc_validate(['doctor_disk_warn_percent' => 5, 'doctor_disk_fail_percent' => 10]))->not->toBe([])
		->and(doctor_casc_validate(['doctor_clock_warn_seconds' => 60, 'doctor_clock_fail_seconds' => 30]))->not->toBe([]);

	$desired = [
		'config' => [
			'doctor_schedule_enabled'    => false,
			'doctor_schedule_interval'   => '15',
			'doctor_alert_emails'        => 'ops@example.test',
			'doctor_alert_warnings'      => true,
			'doctor_poller_warn_percent' => 75,
			'doctor_disk_warn_percent'   => 15,
			'doctor_disk_fail_percent'   => 5,
			'doctor_clock_warn_seconds'  => 10,
			'doctor_clock_fail_seconds'  => 120
		]
	];

	expect(doctor_casc_validate($desired))->toBe([]);

	$plan = doctor_casc_plan($desired);
	expect($plan)->not->toBeEmpty()
		->and($plan[0]['operation'])->toBe('update')
		->and($plan[0])->toHaveKeys(['operation', 'key', 'from', 'to', 'message']);

	$badPlan = doctor_casc_plan(['doctor_state' => 'injected']);
	expect($badPlan)->toHaveCount(1)
		->and($badPlan[0]['operation'])->toBe('error')
		->and($badPlan[0]['key'])->toBe('doctor');

	$applied = doctor_casc_apply($desired, 'planhash', []);
	expect($applied['ok'])->toBeTrue()
		->and($applied['applied'])->toBeTrue()
		->and($GLOBALS['doctor_test_settings']['doctor_schedule_enabled'])->toBe('')
		->and($GLOBALS['doctor_test_settings']['doctor_schedule_interval'])->toBe('15')
		->and($GLOBALS['doctor_test_settings']['doctor_alert_emails'])->toBe('ops@example.test')
		->and($GLOBALS['doctor_test_settings']['doctor_alert_warnings'])->toBe('on')
		->and($GLOBALS['doctor_test_settings']['doctor_poller_warn_percent'])->toBe('75');

	// Re-planning after apply yields zero changes.
	expect(doctor_casc_plan($desired))->toBe([]);

	// Applying invalid payload fails closed without mutating settings.
	$failedApply = doctor_casc_apply(['doctor_state' => 'injected']);
	expect($failedApply['ok'])->toBeFalse()
		->and($failedApply['applied'])->toBeFalse()
		->and($failedApply['errors'])->not->toBe([])
		->and($GLOBALS['doctor_test_settings']['doctor_state'])->toBe('database.connection=pass');
});

test('CaSC validate enforces threshold ordering against effective stored configuration on partial updates', function () {
	$GLOBALS['doctor_test_settings'] = [
		'doctor_disk_warn_percent'  => '4',
		'doctor_disk_fail_percent'  => '2',
		'doctor_clock_warn_seconds' => '10',
		'doctor_clock_fail_seconds' => '20'
	];

	// Invalid single-key partial updates violating stored counterparts must fail validation.
	expect(doctor_casc_validate(['doctor_disk_fail_percent' => 4]))->not->toBe([])
		->and(doctor_casc_validate(['doctor_disk_fail_percent' => 8]))->not->toBe([])
		->and(doctor_casc_validate(['doctor_disk_warn_percent' => 2]))->not->toBe([])
		->and(doctor_casc_validate(['doctor_disk_warn_percent' => 1]))->not->toBe([])
		->and(doctor_casc_validate(['doctor_clock_warn_seconds' => 20]))->not->toBe([])
		->and(doctor_casc_validate(['doctor_clock_warn_seconds' => 30]))->not->toBe([])
		->and(doctor_casc_validate(['doctor_clock_fail_seconds' => 10]))->not->toBe([])
		->and(doctor_casc_validate(['doctor_clock_fail_seconds' => 5]))->not->toBe([]);

	// Valid single-key partial updates succeed and plan/apply only the submitted key.
	expect(doctor_casc_validate(['doctor_disk_fail_percent' => 3]))->toBe([])
		->and(doctor_casc_validate(['doctor_clock_warn_seconds' => 15]))->toBe([]);

	$plan = doctor_casc_plan(['doctor_disk_fail_percent' => 3]);
	expect($plan)->toHaveCount(1)
		->and($plan[0]['key'])->toBe('doctor_disk_fail_percent')
		->and($plan[0]['to'])->toBe('3');

	$applied = doctor_casc_apply(['doctor_disk_fail_percent' => 3]);
	expect($applied['ok'])->toBeTrue()
		->and($applied['applied'])->toBeTrue()
		->and($applied['changes'])->toHaveCount(1)
		->and($GLOBALS['doctor_test_settings']['doctor_disk_fail_percent'])->toBe('3')
		->and($GLOBALS['doctor_test_settings']['doctor_disk_warn_percent'])->toBe('4');
});

test('CaSC apply reports failure and lists failed keys when a configuration write does not persist', function () {
	$GLOBALS['doctor_test_settings'] = [
		'doctor_schedule_interval'   => '60',
		'doctor_poller_warn_percent' => '80'
	];
	$GLOBALS['doctor_test_settings_persisted'] = [
		'doctor_schedule_interval'   => '60',
		'doctor_poller_warn_percent' => '80'
	];
	$GLOBALS['doctor_test_settings_write_fail'] = ['doctor_poller_warn_percent'];

	$result = doctor_casc_apply([
		'doctor_schedule_interval'   => '15',
		'doctor_poller_warn_percent' => 70
	]);

	expect($result['ok'])->toBeFalse()
		->and($result['applied'])->toBeFalse()
		->and($result['failed_keys'])->toBe(['doctor_poller_warn_percent'])
		->and($result['errors'])->toContain('Failed to persist configuration key: doctor_poller_warn_percent')
		->and($result['changes'])->toHaveCount(1)
		->and($result['changes'][0]['key'])->toBe('doctor_schedule_interval')
		->and($GLOBALS['doctor_test_settings']['doctor_poller_warn_percent'])->toBe('80');
});

test('doctor_api_register_resources appends canonical read-only descriptors referencing schema/doctor.schema.yaml', function () {
	$existing  = [['plugin' => 'other', 'collection' => 'otherItems']];
	$resources = doctor_api_register_resources($existing);

	expect($resources)->toHaveCount(2)
		->and($resources[0]['collection'])->toBe('otherItems');

	$descriptor = $resources[1];
	expect($descriptor['plugin'])->toBe('doctor')
		->and($descriptor['collection'])->toBe('doctorChecks')
		->and($descriptor['collection'])->toMatch('/^[a-z][A-Za-z0-9]{2,63}$/')
		->and($descriptor['singleton'])->toBe('doctorCheck')
		->and($descriptor['realm_read'])->toBe('doctor_view.php')
		->and($descriptor['schema'])->toBe('schema/doctor.schema.yaml')
		->and(is_callable($descriptor['handlers']['list']))->toBeTrue()
		->and(is_callable($descriptor['handlers']['get']))->toBeTrue();

	$listed = call_user_func($descriptor['handlers']['list'], ['user_id' => 7]);
	expect($listed)->not->toBeEmpty()
		->and($listed[0]['id'])->toBe('doctor.privileges')
		->and($listed[0]['name'])->toBe('doctorChecks/doctor.privileges');

	$found = call_user_func($descriptor['handlers']['get'], 'doctor.privileges', ['user_id' => 7]);
	expect($found)->not->toBeNull()
		->and($found['id'])->toBe('doctor.privileges');

	expect(call_user_func($descriptor['handlers']['get'], 'nonexistent.check', ['user_id' => 7]))->toBeNull()
		->and(call_user_func($descriptor['handlers']['get'], '', ['user_id' => 7]))->toBeNull();

	expect(is_file(dirname(__DIR__) . '/schema/doctor.schema.yaml'))->toBeTrue();
});

test('setup lifecycle, navigation, settings, and console page helpers behave as expected', function () {
	plugin_doctor_install();
	expect($GLOBALS['doctor_test_hook_registrations'])->toHaveCount(8);

	expect(plugin_doctor_check_config())->toBeTrue()
		->and(plugin_doctor_upgrade())->toBeFalse();

	$nav = doctor_draw_navigation_text([]);
	expect($nav)->toHaveKeys(['doctor.php:', 'doctor_view.php:', 'doctor_operator.php:'])
		->and($nav['doctor_view.php:']['url'])->toBe('doctor_view.php')
		->and($nav['doctor_operator.php:']['url'])->toBe('doctor_operator.php');

	expect(doctor_is_console_page('plugins/doctor/doctor.php'))->toBeTrue()
		->and(doctor_is_console_page('plugins/doctor/doctor_view.php'))->toBeTrue()
		->and(doctor_is_console_page('plugins/doctor/doctor_operator.php'))->toBeTrue()
		->and(doctor_is_console_page('graphs.php'))->toBeFalse();

	global $menu, $tabs, $settings;
	$menu     = [];
	$tabs     = [];
	$settings = [];
	doctor_test_installed_plugin();

	$version = plugin_doctor_version();
	expect($version)->toHaveKey('version');

	// Simulate an existing install already on 0.6.1 before hook revision 2.
	$GLOBALS['doctor_test_settings']['doctor_hooks_version'] = $version['version'];
	$GLOBALS['doctor_test_hook_registrations'] = [];

	doctor_config_arrays();
	expect($GLOBALS['doctor_test_hook_registrations'])->toHaveCount(8)
		->and($GLOBALS['doctor_test_settings']['doctor_hooks_version'])->toBe($version['version'] . ':' . DOCTOR_HOOKS_SCHEMA_VERSION)
		->and($GLOBALS['doctor_test_settings']['doctor_access_version'])->toBe('1')
		->and($GLOBALS['doctor_test_settings']['doctor_workflows_version'])->toBe('1')
		->and($menu['Utilities'])->toHaveKey('plugins/doctor/doctor.php');

	doctor_config_settings();
	expect($tabs)->toHaveKey('doctor')
		->and($settings['doctor'])->toHaveKey('doctor_schedule_enabled')
		->and($settings['doctor'])->toHaveKey('doctor_log_warn_mb');

	$GLOBALS['doctor_test_pdo']->exec('CREATE TABLE settings (name TEXT PRIMARY KEY, value TEXT)');
	plugin_doctor_uninstall();
	$tables = $GLOBALS['doctor_test_pdo']->query("SELECT name FROM sqlite_master WHERE type='table' AND name LIKE 'plugin_doctor_%'")->fetchAll(PDO::FETCH_COLUMN);
	expect($tables)->toBe([]);
});

test('an incomplete upgrade retries without advertising the new release', function ($failure) {
	doctor_test_installed_plugin();
	$db = $GLOBALS['doctor_test_install'];
	$current = plugin_doctor_version()['version'];
	$previous = $current . ':2';
	$GLOBALS['doctor_test_settings']['doctor_hooks_version'] = $previous;
	if ($failure === 'hook') {
		$GLOBALS['doctor_test_skip_hook'] = 'abilities_register';
	} elseif ($failure === 'realm') {
		unset($GLOBALS['doctor_test_realms']['doctor_operator.php']);
	} elseif ($failure === 'version') {
		$db->exec("CREATE TRIGGER refuse_update BEFORE UPDATE ON plugin_config BEGIN SELECT RAISE(IGNORE); END");
	} elseif ($failure === 'disabled') {
		$db->exec('UPDATE plugin_config SET status = 0');
	} elseif ($failure === 'workflow') {
		$GLOBALS['doctor_test_workflow_failure'] = true;
	} elseif ($failure === 'remote') {
		$GLOBALS['config']['poller_id'] = 2;
	}

	doctor_config_arrays();
	expect($db->query('SELECT version FROM plugin_config')->fetchColumn())->toBe('0.6.1')
		->and($GLOBALS['doctor_test_settings']['doctor_hooks_version'])->toBe($previous)
		->and($GLOBALS['doctor_test_version_replications'])->toBe(0);

	if (in_array($failure, ['disabled', 'remote'], true)) {
		expect($GLOBALS['doctor_test_settings'])->toBe(['doctor_hooks_version' => $previous])
			->and($GLOBALS['doctor_test_registrations'])->toBe([])
			->and($GLOBALS['doctor_test_hook_registrations'])->toBe([]);
	}

	unset($GLOBALS['doctor_test_skip_hook'], $GLOBALS['doctor_test_workflow_failure']);
	$db->exec('UPDATE plugin_config SET status = 1');
	$GLOBALS['doctor_test_realms']['doctor_operator.php'] = 21;
	$GLOBALS['config']['poller_id'] = 1;
	$db->exec('DROP TRIGGER IF EXISTS refuse_update');
	doctor_config_arrays();
	expect($db->query('SELECT version FROM plugin_config')->fetchColumn())->toBe($current)
		->and($GLOBALS['doctor_test_settings']['doctor_hooks_version'])->toBe($current . ':' . DOCTOR_HOOKS_SCHEMA_VERSION)
		->and($GLOBALS['doctor_test_version_replications'])->toBe(1);

	$GLOBALS['doctor_test_hook_registrations'] = [];
	doctor_config_arrays();
	expect($GLOBALS['doctor_test_hook_registrations'])->toBe([])
		->and($GLOBALS['doctor_test_version_replications'])->toBe(1);
})->with(['hook', 'realm', 'workflow', 'version', 'remote', 'disabled']);
