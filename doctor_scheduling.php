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
 * Only fixed Doctor CLI modes or validated binary probes call this helper.
 * exec replaces the POSIX shell so termination targets the actual worker.
 * PHP 5.4 cannot pass an argument array to proc_open().
 *
 * @param array<int,string> $arguments
 * @param int|float $seconds
 * @param int $limit
 * @return array{code:int,stdout:string,stderr:string,error:string}
 */
function doctor_process($arguments, $seconds, $limit = 1048576) {
	$result = ['code' => -1, 'stdout' => '', 'stderr' => '', 'error' => ''];
	// Check before spawning so a disabled function cannot leave an unsupervised worker.
	foreach (['escapeshellarg', 'proc_open', 'stream_set_blocking', 'proc_get_status', 'proc_terminate', 'proc_close'] as $required) {
		if (!function_exists($required)) {
			$result['code'] = 1;
			$result['error'] = 'Process supervision is unavailable. Check ' . $required . ' in the PHP runtime starting the check.';
			return $result;
		}
	}
	$command = implode(' ', array_map('escapeshellarg', $arguments));
	if (DIRECTORY_SEPARATOR !== '\\') {
		$command = 'exec ' . $command;
	}
	$process = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]); // nosemgrep: php.lang.security.exec-use.exec-use
	if (!is_resource($process)) {
		$result['code'] = 1;
		$result['error'] = 'Doctor could not start the supervised process.';
		return $result;
	}
	fclose($pipes[0]);
	stream_set_blocking($pipes[1], false);
	stream_set_blocking($pipes[2], false);
	$deadline = microtime(true) + $seconds;
	while (true) {
		foreach ([1 => 'stdout', 2 => 'stderr'] as $fd => $key) {
			$chunk = fread($pipes[$fd], 8192);
			if ($chunk === false) {
				$result['error'] = 'Doctor could not read the process output.';
				break;
			}
			$result[$key] .= $chunk;
		}
		$status = proc_get_status($process);
		if (strlen($result['stdout']) + strlen($result['stderr']) > $limit) {
			$result['error'] = 'Doctor process exceeded its output limit.';
		}
		if ($result['error'] !== '' || microtime(true) >= $deadline) {
			if ($result['error'] === '') {
				$result['error'] = 'Doctor process exceeded its ' . $seconds . '-second time limit.';
			}
			proc_terminate($process, 9);
			break;
		}
		if (!$status['running'] && feof($pipes[1]) && feof($pipes[2])) {
			if ($status['exitcode'] >= 0) {
				$result['code'] = $status['exitcode'];
			}
			break;
		}
		// Older PHP only reports the exit code once, even while output remains.
		if (!$status['running'] && $status['exitcode'] >= 0) {
			$result['code'] = $status['exitcode'];
		}
		usleep(10000);
	}
	fclose($pipes[1]);
	fclose($pipes[2]);
	$closed = proc_close($process);
	if ($result['code'] < 0 && $closed >= 0) {
		$result['code'] = $closed;
	}
	if ($result['error'] !== '') {
		$result['code'] = 1;
		$result['stdout'] = '';
		$result['stderr'] = '';
	}
	if ($result['code'] < 0) {
		$result['code'] = 1;
		$result['error'] = 'Doctor could not determine the supervised process exit status.';
	}
	return $result;
}

/**
 * Return the SQL expression computing the database-scoped schedule lock name.
 *
 * @return string
 */
function doctor_schedule_lock_sql() {
	// Database-scoped, under MySQL's 64-byte named-lock limit; shared by collectors.
	return "CONCAT('doctor:', LEFT(SHA2(DATABASE(), 256), 56))";
}

/**
 * Cacti 1.2.26 widened settings.value from 2048 to 4096 characters; unknown versions get the smaller limit.
 *
 * @return int
 */
function doctor_setting_value_limit() {
	$version = defined('CACTI_VERSION') ? (string) CACTI_VERSION : '';
	return $version !== '' && version_compare(doctor_short_version($version), '1.2.26', '>=') ? 4096 : 2048;
}

/**
 * Fail closed if a reconnect lost the session lock, including inside a write.
 *
 * @param string $name
 * @param string $value
 * @return void
 */
function doctor_store_setting($name, $value) {
	if (!is_string($value) || strlen($value) > doctor_setting_value_limit()) {
		throw new RuntimeException('Doctor state exceeds the supported settings size.');
	}
	if (empty($GLOBALS['doctor_schedule_lock_held'])) {
		set_config_option($name, $value);
		return;
	}
	$sql = 'INSERT INTO settings (name, value) SELECT ?, ? FROM DUAL WHERE IS_USED_LOCK(' . doctor_schedule_lock_sql() . ') = CONNECTION_ID() ON DUPLICATE KEY UPDATE value = VALUES(value)';
	if (!db_execute_prepared($sql, [$name, $value], false)
		|| (string) db_fetch_cell_prepared('SELECT value FROM settings WHERE name = ? AND IS_USED_LOCK(' . doctor_schedule_lock_sql() . ') = CONNECTION_ID()', [$name], '', false) !== $value) {
		throw new RuntimeException('Doctor could not confirm its state write or no longer owns the schedule lock.');
	}
}

/**
 * Read and decode a bounded JSON-encoded setting value.
 *
 * @param string $name
 * @return array<string,mixed>
 */
function doctor_read_json_setting($name) {
	$text = read_config_option($name, true);
	if (!is_string($text) || strlen($text) > 4096) {
		return [];
	}
	$value = json_decode($text, true);
	return is_array($value) ? $value : [];
}

/**
 * Return the configured scheduled check interval in seconds.
 *
 * @return int
 */
function doctor_schedule_interval() {
	$minutes = (string) read_config_option('doctor_schedule_interval', true);
	return in_array($minutes, ['15', '60', '360', '1440'], true) ? (int) $minutes * 60 : 3600;
}

/**
 * Seconds after a run starts before the next one is due. Runs start from the
 * poller hook, so waiting a full interval from the previous start or finish
 * would always slip one polling cycle; half a cycle of slack keeps the cadence.
 *
 * @return int
 */
function doctor_schedule_due_after() {
	$interval = doctor_schedule_interval();
	return $interval - (int) floor(min(doctor_poller_interval(), $interval) / 2);
}

/**
 * A report stays current for one interval, one polling cycle, and the worker limit with margin.
 *
 * @return int
 */
function doctor_report_max_age() {
	return doctor_schedule_interval() + doctor_poller_interval() + 180;
}

/**
 * Verify that scheduled diagnostic reports are completing within their cadence.
 *
 * @param int $now
 * @return array<string,mixed>
 */
function doctor_check_schedule($now) {
	if ((string) read_config_option('doctor_schedule_enabled', true) !== 'on') {
		return doctor_result('doctor.schedule', 'Doctor', 'pass', __('Scheduled report freshness', 'doctor'), __('Scheduled checks are disabled. Enable them in Settings > Doctor to retain samples and alert on changes.', 'doctor'), '', 'not_applicable');
	}
	$started = (int) read_config_option('doctor_last_started', true);
	$completed = (int) read_config_option('doctor_last_completed', true);
	$age = $now - $completed;
	$detail = __('Last started: %s; last completed: %s.', $started > 0 ? __('%s UTC', gmdate('Y-m-d H:i:s', $started), 'doctor') : __('never', 'doctor'), $completed > 0 ? __('%s UTC', gmdate('Y-m-d H:i:s', $completed), 'doctor') : __('never', 'doctor'), 'doctor');
	if ($completed <= 0 || $age < 0 || $age > doctor_report_max_age() || ($started > $completed && $now - $started > 180)) {
		return doctor_result('doctor.schedule', 'Doctor', 'warn', __('Scheduled report freshness', 'doctor'), $detail . ' ' . __('Results are missing or stale. Check the primary poller and DOCTOR log for startup, timeout, or persistence errors.', 'doctor'), '', 'not_assessed');
	}
	return doctor_result('doctor.schedule', 'Doctor', 'pass', __('Scheduled report freshness', 'doctor'), $detail . ' ' . __('A completed diagnostic run is recent; this does not mean all checks passed.', 'doctor'));
}

/**
 * The alert-state errors are thrown in English for the log; the report shows
 * them translated. Any other error text is shown as it is.
 *
 * @param string $message
 * @return string
 */
function doctor_alert_error_text($message) {
	$known = [
		'Doctor alert state is invalid. Restore doctor_alert_pending from backup before retrying.',
		'Doctor alert transitions are invalid; no email was sent.',
	];

	return in_array($message, $known, true) ? __($message, 'doctor') : $message;
}

/**
 * Only compact transitions are retained, never logs, recipients, or credentials.
 *
 * @return array<string,mixed>
 */
function doctor_alert_pending() {
	$pending = doctor_read_json_setting('doctor_alert_pending');
	if ($pending === []) {
		return [];
	}
	if (!isset($pending['events'], $pending['attempts'], $pending['next']) || !is_array($pending['events']) || count($pending['events']) > 64
		|| (array_key_exists('unassessed', $pending) && !is_array($pending['unassessed']))
		|| (isset($pending['omitted']) && (!is_int($pending['omitted']) || $pending['omitted'] < 0))
		|| !is_int($pending['attempts']) || $pending['attempts'] < 0 || $pending['attempts'] > 3 || !is_int($pending['next']) || $pending['next'] < 0) {
		throw new RuntimeException(doctor_n_('Doctor alert state is invalid. Restore doctor_alert_pending from backup before retrying.'));
	}
	foreach ($pending['events'] as $id => $event) {
		if (!is_string($id) || !preg_match('/\A[a-z0-9_.]+\z/', $id) || !is_array($event) || count($event) !== 3
			|| !isset($event[0], $event[1], $event[2]) || !in_array($event[0], ['new', 'pass', 'info', 'warn', 'fail', 'accepted'], true)
			|| !in_array($event[1], ['pass', 'info', 'warn', 'fail', 'accepted'], true) || !is_int($event[2])) {
			throw new RuntimeException(doctor_n_('Doctor alert transitions are invalid; no email was sent.'));
		}
	}
	if (isset($pending['unassessed'])) {
		foreach ($pending['unassessed'] as $id => $flag) {
			if ($flag !== true || !isset($pending['events'][$id]) || $pending['events'][$id][1] !== 'warn') {
				throw new RuntimeException(doctor_n_('Doctor alert transitions are invalid; no email was sent.'));
			}
		}
	}
	return $pending;
}

/**
 * Transitions that could not be stored individually, still counted for delivery.
 *
 * @param array<string,mixed> $pending
 * @return int
 */
function doctor_alert_omitted($pending) {
	return isset($pending['omitted']) ? (int) $pending['omitted'] : 0;
}

/**
 * Store the outbox within the settings column. When too many checks change at
 * once, the least severe and oldest transitions are summarized as a count, so
 * the run still completes and the email still reports every change.
 *
 * @param array<string,mixed> $pending
 * @return void
 */
function doctor_store_alert_pending($pending) {
	$rank = ['pass' => 0, 'info' => 0, 'accepted' => 0, 'warn' => 1, 'fail' => 2];
	$json = json_encode($pending);
	while (strlen($json) > doctor_setting_value_limit() && $pending['events'] !== []) {
		$drop = null;
		foreach ($pending['events'] as $id => $event) {
			if ($drop === null || $rank[$event[1]] < $rank[$pending['events'][$drop][1]]
				|| ($rank[$event[1]] === $rank[$pending['events'][$drop][1]] && $event[2] < $pending['events'][$drop][2])) {
				$drop = $id;
			}
		}
		unset($pending['events'][$drop], $pending['unassessed'][$drop]);
		$pending['omitted'] = doctor_alert_omitted($pending) + 1;
		$json = json_encode($pending);
	}
	doctor_store_setting('doctor_alert_pending', $json);
}

/**
 * Check whether retained alert transitions are waiting for retry or stalled.
 *
 * @param int $now
 * @return array<string,mixed>
 */
function doctor_check_alert_delivery($now) {
	try {
		$pending = doctor_alert_pending();
	} catch (Exception $error) {
		return doctor_result('doctor.alert_delivery', 'Doctor', 'warn', __('Alert delivery', 'doctor'), doctor_alert_error_text($error->getMessage()), '', 'not_assessed');
	}
	if ($pending !== []) {
		$detail = __('%d check transitions await delivery; attempts: %d of 3.', count($pending['events']) + doctor_alert_omitted($pending), $pending['attempts'], 'doctor');
		$detail .= ' ' . ($pending['attempts'] >= 3 ? __('Automatic retries exhausted. Correct Cacti mail settings, then run Doctor with --scheduled --retry-alerts as the poller user.', 'doctor') : __('Next eligible retry: %s UTC, after a primary poller cycle.', gmdate('Y-m-d H:i:s', $pending['next']), 'doctor'));
		if (trim((string) read_config_option('doctor_alert_emails', true)) === '') {
			$detail .= ' ' . __('No alert recipients are currently configured; pending transitions are retained.', 'doctor');
		}
		return doctor_result('doctor.alert_delivery', 'Doctor', 'warn', __('Alert delivery', 'doctor'), $detail);
	}
	return doctor_result('doctor.alert_delivery', 'Doctor', 'pass', __('Alert delivery', 'doctor'), __('No retained alert is awaiting delivery. Mail-server acceptance does not prove inbox delivery.', 'doctor'));
}

/**
 * Attempt delivery of retained alert transitions within the bounded retry budget.
 *
 * @param int $now
 * @param bool $retry
 * @return void
 */
function doctor_retry_alerts($now, $retry = false) {
	$pending = doctor_alert_pending();
	$recipients = trim((string) read_config_option('doctor_alert_emails', true));
	if ($pending === [] || $recipients === '') {
		return;
	}
	$policies = doctor_acceptances();
	foreach ($pending['events'] as $id => $event) {
		if ($event[1] === 'warn' && $event[0] !== 'fail' && !isset($pending['unassessed'][$id])) {
			$check = doctor_apply_acceptances([doctor_result($id, '', 'warn', '', '')], $now, $policies);
			if ($check[0]['accepted']) {
				unset($pending['events'][$id]);
			}
		}
	}
	if ($pending['events'] === [] && doctor_alert_omitted($pending) === 0) {
		doctor_store_setting('doctor_alert_pending', '');
		return;
	}
	if ($retry) {
		$pending['attempts'] = 0;
		$pending['next'] = $now;
	}
	if ($pending['attempts'] >= 3 || $pending['next'] > $now) {
		return;
	}
	// Record the attempt before network I/O: interruption cannot cause a retry storm.
	$pending['attempts']++;
	$pending['next'] = $now + 300 * pow(3, $pending['attempts'] - 1);
	doctor_store_alert_pending($pending);
	$lines = [__('Doctor retained status changes (UTC). Repeated changes for one check are coalesced; an out-and-back transition is retained.', 'doctor'), ''];
	foreach ($pending['events'] as $id => $event) {
		$lines[] = __('%s: %s -> %s (latest change %s)', $id, $event[0], $event[1], gmdate('Y-m-d H:i:s', $event[2]), 'doctor');
	}
	if (doctor_alert_omitted($pending) > 0) {
		$lines[] = __('%d further status changes are not listed because the alert queue reached its storage limit.', doctor_alert_omitted($pending), 'doctor');
	}
	$lines[] = '';
	$lines[] = __('Open Utilities > Doctor for current measurements, recommended actions, and verification steps.', 'doctor');
	$error = send_mail($recipients, '', __('Cacti Doctor: %d retained status changes', count($pending['events']) + doctor_alert_omitted($pending), 'doctor'), implode("\n", $lines));
	if ($error === '') {
		doctor_store_setting('doctor_alert_pending', '');
		doctor_store_setting('doctor_alert_last_success', (string) $now);
	} else {
		// Mailer errors can contain SMTP credentials or server responses.
		cacti_log('Doctor alert delivery failed; retained for a bounded retry. Check Cacti mail settings.', false, 'DOCTOR');
	}
}

/**
 * Caller holds the schedule lock. Persist the outbox before acknowledging state.
 *
 * @param array<int,array<string,mixed>> $results
 * @param int $now
 * @return array<int,array<string,string>>
 */
function doctor_run_scheduled($results, $now) {
	if (empty($GLOBALS['doctor_schedule_lock_held'])) {
		throw new RuntimeException('Doctor scheduled state can only be updated while holding its database lock.');
	}
	// Self-monitoring rows must not generate mail about their own pending mail.
	$tracked = array_values(array_filter($results, function ($result) {
		return !in_array($result['id'], ['doctor.schedule', 'doctor.alert_delivery'], true);
	}));
	$tracked = doctor_apply_acceptances($tracked, $now);
	$alertResults = $tracked;
	$unassessed = [];
	foreach ($alertResults as &$r) {
		if (!empty($r['accepted'])) {
			$r['status'] = 'accepted';
		} elseif ($r['status'] === 'warn' && isset($r['assessment']) && $r['assessment'] !== 'assessed') {
			$unassessed[$r['id']] = true;
		}
	}
	unset($r);
	$alertState = read_config_option('doctor_alert_state', true);
	$previous = doctor_state_decode($alertState !== '' ? $alertState : read_config_option('doctor_state', true));
	$changes = doctor_state_changes($previous, $alertResults, (string) read_config_option('doctor_alert_warnings', true) === 'on');
	$changes = array_values(array_filter($changes, function ($change) {
		return !($change['to'] === 'accepted' && $change['from'] !== 'fail') && !($change['from'] === 'accepted' && $change['to'] === 'pass');
	}));
	$pending = doctor_alert_pending();
	$storePending = false;
	if ($changes !== [] && (trim((string) read_config_option('doctor_alert_emails', true)) !== '' || $pending !== [])) {
		if ($pending === []) {
			$pending = ['events' => [], 'attempts' => 0, 'next' => $now];
		}
		foreach ($changes as $change) {
			$id = $change['id'];
			$from = isset($pending['events'][$id]) ? $pending['events'][$id][0] : $change['from'];
			$pending['events'][$id] = [$from, $change['to'], $now];
			unset($pending['unassessed'][$id]);
		}
		if (count($pending['events']) > 64) {
			throw new RuntimeException('Doctor alert queue is full; retained state was not acknowledged.');
		}
		// New transitions renew the delivery budget, unchanged failures do not.
		$pending['attempts'] = 0;
		$pending['next'] = $now;
		$storePending = true;
	}
	// A read can fail while a warning is awaiting retry without changing its status.
	// Keep the original retry budget and the three-field event format.
	foreach ($unassessed as $id => $flag) {
		if (isset($pending['events'][$id]) && $pending['events'][$id][1] === 'warn' && !isset($pending['unassessed'][$id])) {
			$pending['unassessed'][$id] = $flag;
			$storePending = true;
		}
	}
	if ($storePending) {
		doctor_store_alert_pending($pending);
	}
	// Retain only aggregate history; never persist device details or log excerpts for viewers.
	$history = doctor_read_json_setting('doctor_report_history');
	$summary = doctor_result_counts(array_values(array_filter($tracked, function ($result) {
		return !in_array($result['id'], ['devices.health', 'filesystem.rrd_files', 'filesystem.rrd_stale'], true);
	})));
	$history[] = [$now, $summary['pass'], $summary['warn'], $summary['fail']];
	doctor_store_setting('doctor_report_history', json_encode(array_slice($history, -20)));
	doctor_store_setting('doctor_alert_state', doctor_state_encode($alertResults));
	doctor_store_setting('doctor_state', doctor_state_encode($tracked));
	doctor_store_setting('doctor_last_run', (string) $now);
	foreach ($changes as $change) {
		cacti_log('Doctor check ' . $change['id'] . ' changed from ' . $change['from'] . ' to ' . $change['to'], false, 'DOCTOR');
	}
	return $changes;
}

/**
 * Execute the locked scheduled diagnostic and alert delivery worker.
 *
 * @param bool $dueOnly
 * @param bool $retry
 * @param bool $alertsOnly
 * @return int CLI exit code; the supervisor bounds bootstrap, checks and mail.
 */
function doctor_scheduled_worker($dueOnly = false, $retry = false, $alertsOnly = false) {
	global $config;
	if (isset($config['poller_id']) && (int) $config['poller_id'] > 1) {
		cacti_log('Doctor scheduled checks run only on the primary poller.', false, 'DOCTOR');
		return 1;
	}
	if ((string) db_fetch_cell('SELECT GET_LOCK(' . doctor_schedule_lock_sql() . ', 0)', '', false) !== '1') {
		print __('Doctor schedule is already running or the database lock is unavailable.', 'doctor') . PHP_EOL;
		return 1;
	}
	$GLOBALS['doctor_schedule_lock_held'] = true;
	$exit = 0;
	try {
		$now = time();
		$completed = (int) read_config_option('doctor_last_completed', true);
		$started = (int) read_config_option('doctor_last_started', true);
		// The poller hook applies failure backoff; an incomplete previous run is always retried here.
		$runChecks = !$dueOnly || $completed <= 0 || $completed < $started || $now < $started || $now - $started >= doctor_schedule_due_after();
		// An alert-only launch must not bypass the hook's check backoff.
		if ($alertsOnly || ($dueOnly && (string) read_config_option('doctor_schedule_enabled', true) !== 'on')) {
			$runChecks = false;
		}
		if ($runChecks) {
			doctor_store_setting('doctor_last_started', (string) $now);
			$sample = null;
			$previousSample = doctor_read_json_setting('doctor_database_sample');
			$results = doctor_run_checks($sample, $previousSample);
			$changes = doctor_run_scheduled($results, time());
			if (is_array($sample)) {
				doctor_store_setting('doctor_database_sample', json_encode($sample));
			}
			if (PHP_SAPI === 'cli' && function_exists('db_execute_prepared')) {
				doctor_store_setting('doctor_last_completed', (string) time());
			} else {
				set_config_option('doctor_last_completed', (string) time());
			}
			print count($changes) . ' checks changed status.' . PHP_EOL;
		}
		doctor_retry_alerts(time(), $retry);
	} catch (Exception $error) {
		cacti_log('Doctor scheduled run failed to complete; previous completion timestamp remains available. ' . doctor_redact($error->getMessage()), false, 'DOCTOR');
		$exit = 1;
	}
	db_fetch_cell('SELECT RELEASE_LOCK(' . doctor_schedule_lock_sql() . ')', '', false);
	$GLOBALS['doctor_schedule_lock_held'] = false;
	return $exit;
}

/**
 * Launch the supervised background worker from Cacti's poller_bottom hook when due.
 *
 * @return void
 */
function doctor_poller_bottom() {
	global $config;
	if ((isset($config['poller_id']) && (int) $config['poller_id'] > 1) || (string) read_config_option('doctor_schedule_enabled', true) !== 'on') {
		return;
	}
	$now = time();
	$completed = (int) read_config_option('doctor_last_completed', true);
	$launched = (int) read_config_option('doctor_last_launch', true);
	// Anchor the cadence on check launches and starts, not completions, so run
	// time does not delay the next slot. doctor_last_run is written after the
	// checks finish, so it is only a fallback for installs that predate both.
	// Alert-only launches are tracked apart.
	$anchor = max($launched, (int) read_config_option('doctor_last_started', true));
	if ($anchor <= 0) {
		$anchor = (int) read_config_option('doctor_last_run', true);
	}
	$failures = max(0, (int) read_config_option('doctor_schedule_failures', true));
	$failed = $anchor > 0 && $completed < $anchor;
	if ($anchor <= 0 || $now < $anchor) {
		$checksDue = true;
	} elseif ($failed) {
		// Retry an incomplete run after 5, 10, 20... minutes, never later than its normal slot.
		$checksDue = $now - $anchor >= min(doctor_schedule_due_after(), 300 * pow(2, min($failures, 8)));
	} else {
		$checksDue = $now - $anchor >= doctor_schedule_due_after();
	}
	$alertsDue = false;
	try {
		$pending = doctor_alert_pending();
		$alertsDue = $pending !== [] && $pending['attempts'] < 3 && $pending['next'] <= $now && trim((string) read_config_option('doctor_alert_emails', true)) !== '';
	} catch (Exception $error) {
		cacti_log($error->getMessage(), false, 'DOCTOR');
	}
	// A launch is not evidence of completion. The worker lock handles concurrent hooks.
	$lastLaunch = max($launched, (int) read_config_option('doctor_last_alert_launch', true));
	if ((!$checksDue && !$alertsDue) || ($now >= $lastLaunch && $now - $lastLaunch < 180)) {
		return;
	}
	$php = (string) read_config_option('path_php_binary', true);
	$refusal = doctor_binary_execution_refusal('path_php_binary', $php, doctor_running_as_root());
	if ($refusal !== '') {
		cacti_log('Doctor scheduled checks skipped: ' . $refusal, false, 'DOCTOR');
		// Without a launch time the refusal would be logged every poller cycle.
		set_config_option($checksDue ? 'doctor_last_launch' : 'doctor_last_alert_launch', (string) $now);
		return;
	}
	if ($checksDue) {
		set_config_option('doctor_schedule_failures', $failed ? (string) ($failures + 1) : '0');
		set_config_option('doctor_last_launch', (string) $now);
		set_config_option('doctor_last_run', (string) $now);
	} else {
		set_config_option('doctor_last_alert_launch', (string) $now);
	}
	exec_background($php, '-q ' . cacti_escapeshellarg($config['base_path'] . '/plugins/doctor/cli/doctor.php') . ' --scheduled --due' . ($checksDue ? '' : ' --alerts-only')); // nosemgrep: php.lang.security.exec-use.exec-use
}
