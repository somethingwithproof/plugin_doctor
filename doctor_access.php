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

/**
 * Resolve an explicit user ID's Doctor access level for non-session callers such as MCP.
 *
 * @param int $userId
 * @return int
 */
function doctor_user_access_level($userId) {
	if ((int) $userId <= 0 || !function_exists('is_realm_allowed')) {
		return 0;
	}
	foreach ([3 => 'doctor.php', 2 => 'doctor_operator.php', 1 => 'doctor_view.php'] as $level => $file) {
		$id = db_fetch_cell_prepared('SELECT id FROM plugin_realms WHERE plugin = ? AND file = ?', ['doctor', $file]);
		if ($id && is_realm_allowed((int) $id + 100, (int) $userId)) {
			return $level;
		}
	}
	return 0;
}

/**
 * Higher levels include lower capabilities; Cacti resolves user and group grants.
 *
 * @return int
 */
function doctor_access_level() {
	if (empty($_SESSION['sess_user_id']) || !function_exists('is_realm_allowed')) {
		return 0;
	}
	foreach ([3 => 'doctor.php', 2 => 'doctor_operator.php', 1 => 'doctor_view.php'] as $level => $file) {
		$id = db_fetch_cell_prepared('SELECT id FROM plugin_realms WHERE plugin = ? AND file = ?', ['doctor', $file]);
		if ($id && is_realm_allowed((int) $id + 100)) {
			return $level;
		}
	}
	return 0;
}

/**
 * Determine whether the active session can configure Doctor settings and run repairs.
 *
 * @return bool
 */
function doctor_can_configure() {
	return doctor_access_level() === 3 && is_realm_allowed(15);
}

/**
 * Every state-changing request passes this guard before work or output.
 *
 * @param string $action
 * @param string $method
 * @param bool $csrf
 * @return int
 */
function doctor_action_status($action, $method, $csrf) {
	$level = doctor_access_level();
	if (!in_array($action, ['run', 'acknowledge', 'repair', 'accept', 'unaccept'], true)) {
		return 400;
	}
	if ($method !== 'POST') {
		return 405;
	}
	if (!$csrf || $level < 2 || (in_array($action, ['repair', 'accept', 'unaccept'], true) && !doctor_can_configure())) {
		return 403;
	}
	return 200;
}

/**
 * Return enabled devices visible to the current session or a named Cacti user.
 *
 * @param int $userId Cacti user ID, or zero for the current session.
 * @return array<int,array<string,mixed>> Device rows ordered by outage age.
 */
function doctor_visible_device_rows($userId = 0) {
	$total = -1;
	return get_allowed_devices("h.disabled = ''", 'COALESCE(UNIX_TIMESTAMP(status_fail_date), 0) <= 0, status_fail_date, id', '', $total, (int) $userId);
}

/**
 * Device counts and descriptions must use the current user's Cacti ACLs.
 *
 * @return array<string,mixed>
 */
function doctor_visible_devices() {
	if (!function_exists('get_allowed_devices')) {
		return doctor_result('devices.health', 'Devices', 'warn', __('Device availability', 'doctor'), __('Device permissions could not be evaluated.', 'doctor'), '', 'not_assessed');
	}
	// Match the CLI check: outages without a recorded failure time sort last.
	$devices = doctor_visible_device_rows();
	$counts = ['total' => 0, 'down' => 0, 'recovering' => 0];
	$offenders = [];
	foreach ($devices as $device) {
		$counts['total']++;
		$counts['down'] += (int) $device['status'] === 1 ? 1 : 0;
		$counts['recovering'] += (int) $device['status'] === 2 ? 1 : 0;
		if ((int) $device['status'] === 1 && count($offenders) < 3) {
			$device['failed'] = strtotime($device['status_fail_date']);
			$offenders[] = $device;
		}
	}
	return doctor_evaluate_devices($counts, $offenders);
}

/**
 * Remove fields a web report does not need and redact before caching or rendering.
 *
 * @param array<int,array<string,mixed>> $results
 * @return array<int,array<string,mixed>>
 */
function doctor_web_results($results) {
	$visible = [];
	foreach ($results as $result) {
		if (!isset($result['id'], $result['category'], $result['status'], $result['summary'], $result['detail'])
			|| !is_string($result['id']) || !preg_match('/\A[a-z0-9_.]+\z/', $result['id'])
			|| !in_array($result['status'], ['pass', 'warn', 'fail', 'info'], true)) {
			continue;
		}
		// Replace the installation-wide device check and the CLI-only PHP settings.
		if (in_array($result['id'], ['devices.health', 'filesystem.rrd_files', 'filesystem.rrd_stale', 'php.configuration'], true)) {
			continue;
		}
		if ($result['id'] === 'logging.recent_errors' && !is_realm_allowed(18)) {
			continue;
		}
		$isPlugin = isset($result['plugin']) && is_string($result['plugin']) && $result['plugin'] !== '' && $result['plugin'] !== 'doctor';
		$repair   = !$isPlugin && isset($result['repair']) && isset(doctor_available_repairs()[$result['repair']]) ? $result['repair'] : '';
		$entry    = doctor_result($result['id'], doctor_redact((string) $result['category']), $result['status'], doctor_redact((string) $result['summary']), doctor_redact((string) $result['detail']), $repair,
			isset($result['assessment']) ? $result['assessment'] : 'assessed');
		if ($isPlugin) {
			$entry['plugin'] = $result['plugin'];
			if (isset($result['remediation']) && is_string($result['remediation'])) {
				$entry['remediation'] = doctor_redact($result['remediation']);
			}
		}
		$visible[] = $entry;
	}
	$visible[] = doctor_visible_devices();
	if (function_exists('get_allowed_devices')) {
		$ids = [];
		foreach (get_allowed_devices() as $device) {
			$ids[] = (int) $device['id'];
		}
		$visible[] = doctor_check_rrd_stale($ids);
	}
	$visible[] = doctor_check_php_configuration();
	foreach ($visible as &$result) {
		$result['detail'] = doctor_redact($result['detail']);
	}
	unset($result);
	return doctor_apply_acceptances($visible);
}

/**
 * Reuse the existing supervised CLI; never accept a command or arguments from a request.
 *
 * @return array<string,mixed>
 */
function doctor_run_web_checks() {
	$php = (string) read_config_option('path_php_binary');
	$refusal = doctor_binary_execution_refusal('path_php_binary', $php, doctor_running_as_root());
	if ($php === '' || !is_file($php) || !is_executable($php)) {
		$refusal = __('Check Settings > Paths and confirm that the Cacti web server account can execute the configured PHP CLI file.', 'doctor');
	}
	if ($refusal !== '') {
		$message = __('The configured PHP CLI cannot run Doctor checks.', 'doctor') . ' ' . $refusal;
		cacti_log(doctor_redact(str_replace(["\r", "\n"], ' ', $message)), false, 'DOCTOR');

		return ['error' => $message];
	}
	$run = doctor_process([$php, doctor_base_path() . '/plugins/doctor/cli/doctor.php', '--json'], 120);
	$report = json_decode($run['stdout'], true);
	if ($run['error'] !== '' || !in_array($run['code'], [0, 1], true) || !isset($report['checks']) || !is_array($report['checks']) || count($report['checks']) > 128) {
		// Only the supervisor's own errors are safe to log. CLI output can include private findings.
		if ($run['error'] !== '') {
			$reason = $run['error'];
		} elseif (!in_array($run['code'], [0, 1], true)) {
			$reason = 'The CLI exited with status ' . $run['code'] . '.';
		} else {
			$reason = 'The CLI returned an invalid report.';
		}
		cacti_log('Doctor web checks failed: ' . $reason, false, 'DOCTOR');

		return ['error' => __('Doctor checks failed or exceeded their time limit. Review the Doctor log.', 'doctor')];
	}
	return ['results' => doctor_web_results($report['checks']), 'time' => time(), 'user' => (int) $_SESSION['sess_user_id']];
}

/**
 * Viewers read compact scheduled state, never raw diagnostic details or global device totals.
 *
 * @param int $now
 * @return array{results:array<int,array<string,mixed>>,time:int,fresh:bool}
 */
function doctor_viewer_results($now) {
	$completed = (int) read_config_option('doctor_last_completed', true);
	$state = doctor_state_decode(read_config_option('doctor_state', true));
	$fresh = read_config_option('doctor_schedule_enabled', true) === 'on' && $completed > 0 && $now >= $completed && $now - $completed <= doctor_report_max_age();
	$results = [];
	foreach ($state as $id => $status) {
		if (in_array($id, ['devices.health', 'filesystem.rrd_files', 'filesystem.rrd_stale'], true) || !preg_match('/\A[a-z0-9_.]+\z/', $id) || !in_array($status, ['pass', 'warn', 'fail', 'info'], true)) {
			continue;
		}
		$results[] = doctor_result($id, doctor_check_category($id), $fresh ? $status : 'unknown', $id, '', '', $fresh ? 'assessed' : 'not_assessed');
	}
	return ['results' => $results, 'time' => $completed, 'fresh' => $fresh];
}

/**
 * Checks whose detail changes every second supply stable evidence instead.
 *
 * @param array<string,mixed> $result
 * @return string
 */
function doctor_finding_fingerprint($result) {
	return hash('sha256', json_encode([$result['id'], $result['status'], isset($result['evidence']) ? $result['evidence'] : $result['detail']]));
}

/**
 * Acknowledgments are personal, expire when evidence changes, and never alter health or alerts.
 *
 * @param array<int,array<string,mixed>> $results
 * @param string $id
 * @param string $fingerprint
 * @return bool
 */
function doctor_acknowledge($results, $id, $fingerprint) {
	foreach ($results as $result) {
		if ($result['id'] === $id && in_array($result['status'], ['warn', 'fail'], true) && doctor_finding_fingerprint($result) === $fingerprint) {
			$user = (int) $_SESSION['sess_user_id'];
			set_config_option('doctor_ack_' . $user . '_' . $id, $fingerprint);
			cacti_log('Doctor finding ' . $id . ' acknowledged by user ' . $user . '; health status unchanged', false, 'DOCTOR');
			return true;
		}
	}
	return false;
}
