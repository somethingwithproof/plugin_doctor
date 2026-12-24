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

/*
 * Runs from the Cacti root against an installed Cacti with Doctor enabled.
 * Unit tests replace get_allowed_devices(), so only this check sends the web
 * page's device query to a real database. Must parse on PHP 5.4.
 *
 *   php plugins/doctor/tests/ci/AssertVisibleDevices.php
 */

require getcwd() . '/include/cli_check.php';
require_once getcwd() . '/lib/auth.php';
require_once getcwd() . '/plugins/doctor/doctor_functions.php';
require_once getcwd() . '/plugins/doctor/doctor_access.php';

$adminId = (int) db_fetch_cell("SELECT id FROM user_auth WHERE username = 'admin'");

if ($adminId <= 0) {
	fwrite(STDERR, 'The admin user is missing.' . PHP_EOL);
	exit(1);
}

$_SESSION['sess_user_id'] = $adminId;

// Oldest outage first; a down device without a recorded failure time sorts last.
$fixtures = array(
	'doctor-ci-recent'  => '2026-11-01 00:00:00',
	'doctor-ci-unknown' => '0000-00-00 00:00:00',
	'doctor-ci-oldest'  => '2026-10-01 00:00:00'
);

$expected = array('doctor-ci-oldest', 'doctor-ci-recent', 'doctor-ci-unknown');
$actual   = array();
$result   = array('status' => '', 'detail' => '');

foreach ($fixtures as $name => $failed) {
	db_execute_prepared("INSERT INTO host (description, hostname, status, status_fail_date, disabled, deleted)
		VALUES (?, '127.0.0.1', 1, ?, '', '')", array($name, $failed));
}

$rows = doctor_visible_device_rows();

foreach (is_array($rows) ? $rows : array() as $row) {
	if (isset($fixtures[$row['description']])) {
		$actual[] = $row['description'];
	}
}

if ($actual === $expected) {
	$result = doctor_visible_devices();
}

db_execute("DELETE FROM host WHERE description LIKE 'doctor-ci-%'");

if ($actual !== $expected) {
	fwrite(STDERR, 'Visible devices: expected ' . implode(', ', $expected) . '; got ' . (count($actual) ? implode(', ', $actual) : 'none') . '.' . PHP_EOL);
	exit(1);
}

if ($result['status'] === 'pass' || strpos($result['detail'], 'doctor-ci-oldest') === false) {
	fwrite(STDERR, 'The device check did not report the down devices: ' . json_encode($result) . PHP_EOL);
	exit(1);
}

print 'The device query returned the down devices in order.' . PHP_EOL;
