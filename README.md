<!-- translations:start -->
[English](README.md) | [简体中文](docs/i18n/zh-CN/README.md) | [हिन्दी](docs/i18n/hi-IN/README.md) | [Español (España)](docs/i18n/es-ES/README.md) | [Español (Latinoamérica)](docs/i18n/es-419/README.md) | [العربية (السعودية)](docs/i18n/ar-SA/README.md) | [Afrikaans](docs/i18n/af-ZA/README.md) | [አማርኛ](docs/i18n/am-ET/README.md) | [العربية (مصر)](docs/i18n/ar-EG/README.md) | [العربية (المغرب)](docs/i18n/ar-MA/README.md) | [Български](docs/i18n/bg-BG/README.md) | [বাংলা](docs/i18n/bn-BD/README.md) | [Bosanski](docs/i18n/bs-BA/README.md) | [Deutsch](docs/i18n/de-DE/README.md) | [Ελληνικά](docs/i18n/el-GR/README.md) | [فارسی](docs/i18n/fa-IR/README.md) | [Filipino](docs/i18n/fil-PH/README.md) | [Français](docs/i18n/fr-FR/README.md) | [Français (Maroc)](docs/i18n/fr-MA/README.md) | [Français (Sénégal)](docs/i18n/fr-SN/README.md) | [Hausa](docs/i18n/ha-NG/README.md) | [עברית](docs/i18n/he-IL/README.md) | [Hrvatski](docs/i18n/hr-HR/README.md) | [Bahasa Indonesia](docs/i18n/id-ID/README.md) | [Igbo](docs/i18n/ig-NG/README.md) | [Italiano](docs/i18n/it-IT/README.md) | [日本語](docs/i18n/ja-JP/README.md) | [ქართული](docs/i18n/ka-GE/README.md) | [한국어](docs/i18n/ko-KR/README.md) | [Latviešu](docs/i18n/lv-LV/README.md) | [Malagasy](docs/i18n/mg-MG/README.md) | [मराठी](docs/i18n/mr-IN/README.md) | [Bahasa Melayu](docs/i18n/ms-MY/README.md) | [Nederlands](docs/i18n/nl-NL/README.md) | [Polski](docs/i18n/pl-PL/README.md) | [Português (Brasil)](docs/i18n/pt-BR/README.md) | [Português (Portugal)](docs/i18n/pt-PT/README.md) | [Русский](docs/i18n/ru-RU/README.md) | [Kinyarwanda](docs/i18n/rw-RW/README.md) | [Soomaali](docs/i18n/so-SO/README.md) | [Српски](docs/i18n/sr-RS/README.md) | [Svenska](docs/i18n/sv-SE/README.md) | [Kiswahili](docs/i18n/sw-KE/README.md) | [தமிழ்](docs/i18n/ta-IN/README.md) | [తెలుగు](docs/i18n/te-IN/README.md) | [ไทย](docs/i18n/th-TH/README.md) | [Türkçe](docs/i18n/tr-TR/README.md) | [Українська](docs/i18n/uk-UA/README.md) | [اردو](docs/i18n/ur-PK/README.md) | [Tiếng Việt](docs/i18n/vi-VN/README.md) | [isiXhosa](docs/i18n/xh-ZA/README.md) | [Yorùbá](docs/i18n/yo-NG/README.md) | [繁體中文](docs/i18n/zh-TW/README.md) | [isiZulu](docs/i18n/zu-ZA/README.md)
<!-- translations:end -->

<h1 align="center">
	<picture>
		<source media="(prefers-color-scheme: dark)" srcset="images/doctor_logo_dark.png">
		<img src="images/doctor_logo.png" width="360" alt="Cacti Doctor: a cactus wearing a stethoscope. Diagnose. Fix. Monitor.">
	</picture>
</h1>

<p align="center">
	<a href="https://github.com/somethingwithproof/plugin_doctor/actions/workflows/ci.yml"><img src="https://github.com/somethingwithproof/plugin_doctor/actions/workflows/ci.yml/badge.svg?branch=develop" alt="CI"></a>
	<a href="https://sonarcloud.io/summary/new_code?id=somethingwithproof_plugin_doctor"><img src="https://sonarcloud.io/api/project_badges/measure?project=somethingwithproof_plugin_doctor&amp;metric=alert_status" alt="Quality Gate Status"></a>
	<a href="https://scorecard.dev/viewer/?uri=github.com/somethingwithproof/plugin_doctor"><img src="https://api.scorecard.dev/projects/github.com/somethingwithproof/plugin_doctor/badge" alt="OpenSSF Scorecard"></a>
	<a href="LICENSE"><img src="https://img.shields.io/badge/license-GPL--2.0--or--later-blue" alt="License: GPL-2.0-or-later"></a>
	<img src="https://img.shields.io/badge/Cacti-1.2.20%2B%20%7C%201.3-2e7d32" alt="Cacti 1.2.20+ and 1.3">
	<img src="https://img.shields.io/badge/PHP-5.4%2B-777bb4?logo=php&logoColor=white" alt="PHP 5.4+">
</p>

Cacti Doctor is a Cacti plugin that diagnoses an installation in one pass and applies small repairs only when an administrator asks for them.

**Status: in development, before 1.0.** The latest release is [0.7.0](https://github.com/somethingwithproof/plugin_doctor/releases/tag/v0.7.0). See [CHANGELOG.md](CHANGELOG.md) for details.

## Screenshots

Diagnostics and scheduling settings in an isolated Cacti 1.2.31 demonstration
installation running PHP 8.3.36, including the Cacti PHP compatibility, upstream
security-support, and database-health checks. Warnings and failures shown here
describe that demo environment.

![Doctor diagnostic table with pass, warning, and failure results](docs/screenshots/diagnostics.png)

![Doctor scheduling, alert, and threshold settings](docs/screenshots/settings.png)

Cacti problems usually surface as symptoms: empty graphs, a poller that stopped, a plugin that will not install. The cause is often a prerequisite that drifted, such as a missing PHP extension in the CLI build, a log directory the poller cannot write, an RRDtool path that points at the wrong binary, or a database without timezone tables. Doctor checks those prerequisites directly and reports each one as pass, warn, or fail with a sentence explaining what it found. The same report is available on a web page, on the command line, and as JSON for monitoring.

## What it checks

| Area | Checks |
|---|---|
| Doctor | Whether Doctor itself runs as root, which would make permission checks describe the wrong account |
| Cacti and PHP | Cacti version, an upgrade the installer never finished, enabled plugins whose files are missing, PHP compatibility with the installed Cacti package, PHP upstream security-support status |
| PHP extensions | Required extensions in the web PHP and in the CLI PHP the poller uses, plus recommended features |
| PHP configuration | `memory_limit`, `max_execution_time`, and `date.timezone`, using Cacti's own recommendations |
| Database | Connectivity, server version against Cacti's recommendation, UTF-8 character set, timezone tables, core tables, clock drift from the PHP host, and the InnoDB settings Cacti flags as errors |
| Database health | Connection capacity, buffer-pool reads, disk temporary tables, connection thread creation, slow statements, and InnoDB log-buffer waits, with workload-dependent tuning suggestions |
| Filesystem | Writable cache, log, and RRA directories; free space for RRD files; active data sources with no RRD file or overdue file updates; `include/config.php` not world-readable; Cacti log writable and not oversized |
| Binaries | PHP CLI, RRDtool, `snmpget`, `snmpwalk`, and Spine when it is the configured poller, including versions where Cacti states one |
| Log | Errors among the most recent Cacti log lines, with the most frequent message |
| Devices | Enabled devices that are down or recovering, the three down longest with their last error, and a failure when most devices are down at once |
| Poller | Poller type and interval, time since the main poller last completed, run time against the interval, poller output that never reached an RRD file, remote pollers that stopped reporting, a stalled Boost, and a Spine configuration that points at a different database |

Every check has a stable ID, such as `database.timezone` or `binary.rrdtool`, so scripts can key on individual results. Enabled plugins can contribute additional checks and support-bundle attachments through the `doctor_register_checks` hook, and Doctor exposes read-only diagnostic abilities to `plugin_mcp` through `abilities_register`.

## Code and test map

| Behavior | Implementation | Test evidence in this repository |
|---|---|---|
| Diagnostic checks and stable report IDs | [doctor_functions.php](doctor_functions.php) | [DoctorFunctionsTest.php](tests/DoctorFunctionsTest.php), [DatabaseHealthTest.php](tests/DatabaseHealthTest.php), [AssertDoctorReport.php](tests/ci/AssertDoctorReport.php) |
| Plugin check hook (`doctor_register_checks`) | [doctor_plugins.php](doctor_plugins.php) | [PluginHooksTest.php](tests/PluginHooksTest.php) |
| MCP diagnostic abilities (`abilities_register`) | [doctor_abilities.php](doctor_abilities.php) | [AbilitiesTest.php](tests/AbilitiesTest.php) |
| Role-scoped access and redacted web reports | [doctor_access.php](doctor_access.php), [doctor_web.php](doctor_web.php) | [AccessTest.php](tests/AccessTest.php), [WebAccessTest.php](tests/WebAccessTest.php) |
| Guided symptom investigations | [doctor_diagnosis.php](doctor_diagnosis.php) | [DiagnosisTest.php](tests/DiagnosisTest.php) |
| RRD freshness and deferred-write handling | [doctor_rrd.php](doctor_rrd.php) | [RrdFreshnessTest.php](tests/RrdFreshnessTest.php) |
| Repair previews, audit history, and accepted warnings | [doctor_workflows.php](doctor_workflows.php), [doctor_web.php](doctor_web.php) | [WorkflowTest.php](tests/WorkflowTest.php) |
| Scheduled checks and alert transitions | [doctor_scheduling.php](doctor_scheduling.php) | [DoctorFunctionsTest.php](tests/DoctorFunctionsTest.php), [WorkflowTest.php](tests/WorkflowTest.php) |

These references identify the implementation and test coverage; they do not say
that every CI job has passed for the current revision. Check the workflow run
for the revision you plan to deploy.

## Database health advice

Doctor's native PHP analyzer reads a fixed set of global MySQL or MariaDB counters through Cacti's existing database connection. It makes two read-only queries per report, requires no extra credentials or executable, and never changes database configuration. These checks appear in the web report, CLI, JSON, monitoring output, support bundle, and scheduled status tracking.

| Check ID | Investigation trigger |
|---|---|
| `database.health_sample` | Less than 24 hours since startup or `FLUSH STATUS`, or unavailable/inconsistent uptime |
| `database.connection_capacity` | Current or recorded peak connections at least 80% of the current `max_connections` |
| `database.buffer_pool_reads` | `Innodb_buffer_pool_reads / Innodb_buffer_pool_read_requests` at least 1%, with at least 10,000 read requests |
| `database.temporary_tables` | `Created_tmp_disk_tables / Created_tmp_tables` at least 25%, with at least 1,000 temporary tables |
| `database.thread_cache` | `Threads_created / Connections` at least 5%, with at least 1,000 connection attempts and `thread_handling=one-thread-per-connection` |
| `database.slow_queries` | `Slow_queries / Queries` at least 1%, with at least 1,000 statements |
| `database.redo_log_waits` | Nonzero `Innodb_log_waits` |

These are Doctor's investigation thresholds, not vendor configuration targets. Except for connection capacity, cumulative advice requires the observation window above. Missing, malformed, duplicate, or oversized counters, insufficient activity, and unsupported thread modes produce warnings instead of a healthy verdict or a tuning recommendation. Warnings can affect Nagios status and scheduled alerts when **Alert on Warnings** is enabled.

Read the measured counters and suggestion together. Cumulative values do not establish current load; counters can have different reset histories and are not an atomic snapshot. Peak connections may reflect an older limit. Slow-query counts depend on `long_query_time`, and MySQL's disk temporary-table counter can omit memory-mapped files. A low ratio does not prove the absence of a bottleneck. Confirm trends under a representative workload, review query plans and connection reuse, and measure memory on the **database host** before changing buffers or connection limits.

If metrics are unavailable, check server support and the Cacti account's access to `SHOW GLOBAL STATUS` and `SHOW GLOBAL VARIABLES`; Doctor does not request elevated credentials. Counter definitions come from the [MySQL status-variable reference](https://dev.mysql.com/doc/refman/8.0/en/server-status-variables.html) and [MariaDB status-variable reference](https://mariadb.com/docs/server/server-management/variables-and-modes/server-status-variables). No MySQLTuner script or code is used.

No schema or configuration migration is needed. Deploy the plugin files normally; reverting those files removes the added diagnostics. Existing scheduled state is refreshed on the next run.

## How it stays safe

A diagnostic tool runs with the poller's or web server's privileges and reads paths from the settings table, so it has to be careful about what it executes and modifies.

- Diagnostics are read-only. They never change files, settings, or data.
- Doctor runs a configured binary only when its file name matches the expected program (`php`, `rrdtool`, `snmpget`, or `snmpwalk`). Anyone who can write the settings table could otherwise choose what Doctor runs. Any other name is reported as a warning and is not executed.
- Doctor never runs configured binaries as root, and it reports when it is running as root.
- Repairs come from a fixed allow-list. Each one needs an authenticated administrator action in the web UI or `--yes` on the CLI, and each one is written to the Cacti log.

## Roadmap

Before 1.0, verify the two reported diagnostic failures on supported Cacti
versions. For [#59](https://github.com/somethingwithproof/plugin_doctor/issues/59),
an operator should see why the PHP CLI could not start and find the same reason
in the Doctor log. For [#60](https://github.com/somethingwithproof/plugin_doctor/issues/60),
run checks as a Doctor Operator with limited device access and select
**Polling is slow**. Confirm that the device report lists only permitted
devices, with undated outages last and no query errors.

The next release rehearsal should also cover an upgrade from 0.7.0 and a
rollback in staging. Compare the JSON check IDs, monitoring exit codes and
realm grants before and after the upgrade.

## Releases

Versions follow SemVer and match the plugin's `INFO` file. See the
[release process](docs/releasing.md) for version selection, CI gates, package
contents, checksums, and rollback instructions.

## Installation

Download `doctor-VERSION.tar.gz` or `doctor-VERSION.zip` and `SHA256SUMS` from
[GitHub Releases](https://github.com/somethingwithproof/plugin_doctor/releases).
Verify the archive's SHA-256 checksum, then extract its `doctor/` directory into
Cacti's `plugins/` directory. These are the installable packages; GitHub's
automatic source archives have a different directory name. To run unreleased
work from `develop`, install from a source checkout.

For source checkouts:

Clone or unpack the repository as `plugins/doctor` inside a Cacti installation. The directory must be named `doctor`, not `plugin_doctor`.

```console
cd /path/to/cacti/plugins
git clone https://github.com/somethingwithproof/plugin_doctor.git doctor
```

Install and enable **Cacti Doctor** from **Configuration > Plugin Management**, then grant a **Doctor Viewer**, **Doctor Operator**, or **Doctor Administrator** realm through Cacti user or group permissions. Existing **Cacti Doctor** grants retain Administrator access after upgrade. The report appears under **Utilities > Cacti Doctor**.

For a first check, run `php plugins/doctor/cli/doctor.php --json` from the
Cacti root as the poller account. Look for a `checks` array in the report.
If the CLI works but a web run fails to start, check **Settings > Paths**
and confirm the web server account can execute the configured PHP file.
Check the Cacti log for the corresponding `DOCTOR` entry.

## Languages

Doctor ships 53 non-English translation catalogs under `locales/po/` and `locales/LC_MESSAGES/` covering Broad Tier 1 (`ar-SA`, `de-DE`, `es-ES`, `es-419`, `fr-FR`, `hi-IN`, `id-ID`, `it-IT`, `ja-JP`, `ko-KR`, `nl-NL`, `pl-PL`, `pt-BR`, `pt-PT`, `ru-RU`, `sv-SE`, `tr-TR`, `uk-UA`, `vi-VN`, `zh-CN`, `zh-TW`), African (`af-ZA`, `am-ET`, `ar-EG`, `ar-MA`, `fr-MA`, `fr-SN`, `ha-NG`, `ig-NG`, `mg-MG`, `rw-RW`, `so-SO`, `sw-KE`, `xh-ZA`, `yo-NG`, `zu-ZA`), Asian (`bn-BD`, `fa-IR`, `he-IL`, `mr-IN`, `ms-MY`, `ta-IN`, `te-IN`, `th-TH`, `ur-PK`, `fil-PH`), and additional European (`bg-BG`, `bs-BA`, `el-GR`, `hr-HR`, `ka-GE`, `lv-LV`, `sr-RS`) locales. Cacti shows a catalog once language support is on (**Configuration > Settings > General > Language Support**) and a user picks a locale that Cacti exposes in its language selector; catalogs for locales not yet listed in Cacti's selector take effect once Cacti adds them. The web page, the settings, and the messages and report text the command line prints follow Cacti's language; the command-line report itself uses the Cacti default language, which stays English unless you change it.

Machine-readable output is never translated: check IDs, JSON keys and status values, the `--format=nagios` and `--format=prometheus` output, log lines, and the support-bundle section headings stay in English so scripts and monitoring keep working in every language. The `summary` and `detail` text of each check is the one translated part of the JSON report.

A Latin American Spanish catalog (`es-419`) ships as well, but neither Cacti 1.2 nor Cacti 1.3 has a Latin American Spanish locale to select, so it takes effect only when Cacti adds one. Until then, choose Spanish (`es-ES`).

Cacti loads a plugin's catalog from `plugins/doctor/locales/LC_MESSAGES/<locale>.mo` with `doctor` as the text domain, on 1.2.x and 1.3 alike (1.3 resolves the plugin directory through its configurable plugins path).

## Access levels

| Realm | Capabilities |
|---|---|
| Doctor Viewer | Read the latest scheduled check statuses, observation time, freshness and recent aggregate history. No diagnostic commands, raw details, configuration or repairs. |
| Doctor Operator | Run a diagnostic report with a 120-second process limit, inspect redacted details, and acknowledge findings. No settings changes or repairs. |
| Doctor Administrator | Operator capabilities plus the existing allow-listed repair and Doctor settings. Repairs and settings also require Cacti's Settings/System Utilities realm. |

The Utilities menu opens the page for the highest Doctor realm granted to the user, including group grants. New Viewer and Operator realms receive no automatic grants. The original realm ID remains attached to `doctor.php` as Administrator, preserving existing user and group access.

Viewer data comes from scheduled checks. Enable scheduling before granting Viewer access; missing or overdue observations display **unknown**, never healthy. History retains the last 20 scheduled aggregate counts and excludes device status. Operators start fresh diagnostics explicitly; ordinary page refreshes use their session's last report.

Device details and totals use the current user's device permissions. Log excerpts additionally require Cacti's Log Administration realm. Secrets are masked before diagnostic details are stored in the web session or rendered. CLI access continues to be governed by the operating-system account.

Acknowledgments are personal and recorded in the Cacti log. They apply only to the same finding and evidence; changed evidence requires a new acknowledgment. They never change pass/warn/fail status, suppress alerts, or mark a failing check healthy. This is separate from accepted-warning exceptions, which affect alert policy without changing the observed status and are described below.

Every action requires POST and a valid CSRF token. Repairs present a separate confirmation page with a non-submitting Cancel link, and record the acting user and result in the Cacti log.

## Command line

Run these from the Cacti root as the Cacti poller user, not root:

```console
php plugins/doctor/cli/doctor.php
php plugins/doctor/cli/doctor.php --json
php plugins/doctor/cli/doctor.php --repair=runtime_directories --yes
```

Text output prints one line per check with its status, category, summary, and detail. `--json` prints a `summary` object with status counts and a `checks` array whose entries carry `id`, `category`, `status`, `summary`, `detail`, and `repair`/`repairable` when an allow-listed repair applies.

| Exit status | Meaning |
|---|---|
| `0` | No check failed, or the requested repair succeeded. Warnings do not change the exit status. |
| `1` | At least one check failed, or a requested repair did not succeed. |
| `2` | Usage error: a repair run without `--yes` (`--preview` does not need it), an unknown repair ID, an unknown output format, an unsupported `--symptom` or format combination, or a Cacti installation that cannot be located. |

Cacti raises `memory_limit` for every CLI script, so the PHP runtime configuration check is only meaningful on the web page.

## Scheduled checks and alerts

Under **Configuration > Settings > Doctor**, turn on **Run Checks on a Schedule** and pick an interval from 15 minutes to a day. After each poller cycle that falls due, Doctor runs every check in a background process, so the poller's own run time is unaffected.

Each run records every check's observed status. Active warning exceptions affect alert policy without changing that observation. When a check starts or stops failing, Doctor writes the change to the Cacti log and, if **Alert Email Addresses** is set, emails those addresses through Cacti's mail settings. **Alert on Warnings** adds changes into and out of warnings. The first run only records a baseline.

Scheduled reports run on the primary poller under a database advisory lock and have a two-minute worker limit. Doctor reports the last start and successful completion so missing or stale results are visible. Results count as current for the interval plus one polling cycle and three minutes. A run that does not complete is retried after 5, 10, 20 and more minutes, up to the normal interval. Failed alert delivery is retained for up to three retries with increasing delays; after that, correct Cacti's mail settings and run `php plugins/doctor/cli/doctor.php --scheduled --retry-alerts` as the poller user. Mail-server acceptance does not confirm inbox delivery.

The same tab sets the thresholds for poller run time (80% of the interval), RRA free disk space (warn below 10%, fail below 2%), database clock drift (warn over 5 seconds, fail over 60), and Cacti log size (100 MB). Empty or invalid values fall back to these defaults.

## Monitoring integration

```console
php plugins/doctor/cli/doctor.php --format=nagios
php plugins/doctor/cli/doctor.php --format=prometheus > /var/lib/node_exporter/textfile/cacti_doctor.prom
```

`--format=nagios` prints one status line with performance data and exits `0` (OK), `1` (WARNING), or `2` (CRITICAL), so Nagios, Icinga, or any compatible system can run it directly. `--format=prometheus` writes the Prometheus text format for node_exporter's textfile collector: `cacti_doctor_check_status` per check (0 pass or accepted warning, 1 actionable warning, 2 failure), `cacti_doctor_check_observed_status` before exceptions, `cacti_doctor_check_accepted`, `cacti_doctor_checks` per status, and `cacti_doctor_last_run_timestamp_seconds`. JSON check rows include an `assessment` field; `not_assessed` means the check could not reach a conclusion from the available data.

## Support bundle

```console
php plugins/doctor/cli/doctor.php --bundle=/tmp/cacti-doctor.txt
```

The bundle is a single text file with the Doctor, Cacti, PHP, OS, and database versions, poller and Boost statistics, the full report, any plugin support-bundle attachments under `== Plugin attachments`, and the last 200 lines of the Cacti log. Values that follow password, secret, token, community, and key names are masked. Doctor creates the file readable only by its owner and refuses to overwrite an existing file. Review it before posting it anywhere.

## Repair policy

Doctor includes one repair, `runtime_directories`. It creates missing Cacti runtime directories and adds owner read, write, and execute bits without removing existing permissions.

It targets `$cache_path`, `$log_path`, and `$rra_path` on Cacti 1.3, or the installation's `cache`, `log`, and `rra` directories otherwise. It skips directories that are already writable, refuses directories outside the Cacti installation (such as a log directory under `/var/log`), refuses symbolic links, and refuses to run as root. It never follows `path_cactilog`, so a log file configured inside a code directory cannot redirect the repair there. The diagnostic still checks the configured log file's directory on every release.

It does not change ownership, run shell commands, rewrite configuration, or modify Cacti application data. New repairs must each include a diagnostic, an allow-listed handler, confirmation, audit logging, and tests.

## Investigating symptoms

Operators and Administrators can select **Investigate a symptom** on the Doctor page. The same rules are available through `--symptom=graphs_stopped`, `slow_polling`, `devices_missing`, or `alerts_missing`, with text or JSON output. Support bundles include relevant symptom investigations.

Each candidate lists the observed checks and a next verification step. Candidates are hypotheses, not confirmed root causes. Missing, unassessed or stale observations never establish a cause. Web investigations use the permission-filtered report; CLI reports use the operating-system account's access.

## RRD update freshness

`filesystem.rrd_stale` checks up to 500 active data sources, excluding disabled and down devices. On larger installations the sample changes every hour, so repeated runs cover different files. It compares file modification times with the larger of the poller interval, source RRD step and profile step, multiplied by **RRD Stale Intervals** (default 3). It shows the three oldest stale files and the number of affected devices. Web results include only permitted devices.

`filesystem.rrd_files` is a separate existence check. It looks for the RRD file of up to 5,000 active data sources, including those on disabled or down devices, and uses the same hourly sample.

Boost adds twice its configured flush interval as a disk-write allowance. For another deferred writer, configure **Deferred RRD Write Allowance (seconds)**. An advertised `RRDCACHED_ADDRESS` without an allowance, or an invalid Boost interval, produces an unassessed result. Doctor never flushes a cache to perform this check. Modification time is evidence of disk activity, not proof of successful data collection. External caching that Doctor cannot detect must be configured explicitly.

Missing, unreadable and future-dated files are counted in the detail. The result is unassessed only when no sampled file is readable. A sampled result says that it covers only part of the installation; a pass does not cover unsampled files.

## Repair previews and audit history

The Administrator repair page shows each affected path, its proposed action, current permissions and target permissions. Approval is tied to that preview, the acting user and a five-minute lifetime. Confirmation consumes the preview; a changed filesystem requires another preview. Root execution, paths outside the installation, links requiring repair and unmet filesystem permissions prevent approval.

`--repair=runtime_directories --preview` prints a read-only JSON plan. `--repair=runtime_directories --yes` approves a freshly computed CLI plan and rechecks it before execution. The CLI account must already be authorized to repair the installation; it does not inherit web roles.

A structured `repair.started` record must be saved before any filesystem change. A linked `repair.completed` record contains the post-repair snapshot and verification result. An interrupted operation leaves a started record for investigation. A completion-audit failure is reported as a failure even if filesystem changes occurred. Doctor adds owner permissions and creates directories; it does not attempt automatic rollback.

Administrators with Cacti's Settings/System Utilities permission can read the latest 20 audit entries on the Doctor page. The plugin retains the latest 200 records in `plugin_doctor_audit`; the Cacti log also records their IDs, actions and actors. Audit payloads are redacted.

## Accepted warnings

Administrators with Cacti's Settings/System Utilities permission can create a **Warning exception** from a fresh, assessed warning on the Doctor page. An exception requires an owner, a reason and a UTC review date within 90 days. It expires at midnight UTC at the start of that date. Up to 100 exceptions can be configured. The list displays expired entries and IDs not present in the current report, and allows removal.

The observed warning remains visible, with its owner, reason and expiry in diagnostic details. JSON retains the observed status and adds `accepted` and `acceptance` metadata. Nagios excludes active accepted warnings from its exit severity but names them in its output. Prometheus exports both observed and actionable severity. Ordinary CLI exit status remains unchanged: warnings already exit zero, failures exit one.

Scheduled warning alerts are suppressed while the exception applies; expiry or removal makes a continuing warning eligible for warning alerts again. Failure transitions and recovery from failure remain eligible for alerts. An unassessed result or failure cannot be accepted. Personal acknowledgment is separate and does not suppress anything. Exception creation and removal are transactional with the audit record.

Upgrade creates `plugin_doctor_audit` and `plugin_doctor_acceptance` without changing Cacti application data. Export any history you need before uninstalling: uninstall removes both plugin tables and its settings. Reverting the plugin files leaves the tables available for investigation, but older versions do not honor warning exceptions.

## Plugin checks (`doctor_register_checks`)

Enabled Cacti plugins can contribute read-only diagnostic checks and optional support-bundle attachments by registering a `doctor_register_checks` hook:

```php
api_plugin_register_hook('sample', 'doctor_register_checks', 'sample_doctor_checks', 'setup.php');
```

Doctor invokes enabled, non-integrated plugins registered on `doctor_register_checks` (skipping `doctor` and `cacti`), resolving the hook file strictly inside the plugin's own directory. The callback receives `['mode' => 'run' | 'list', 'plugin' => '<slug>']` and returns either a list of check descriptors or an envelope with `checks` and optional `attachments`:

```php
function sample_doctor_checks($context) {
	return [
		'checks' => [
			[
				'id'          => 'sample.queue_depth',
				'plugin'      => 'sample',
				'category'    => 'Sample',
				'title'       => 'Sample queue depth',
				'status'      => 'ok',
				'message'     => 'Queue is healthy.',
				'details'     => ['pending' => 0],
				'remediation' => ''
			]
		],
		'attachments' => [
			[
				'title'   => 'Sample diagnostics',
				'content' => "worker=ok\n"
			]
		]
	];
}
```

Every plugin check descriptor is validated before inclusion:

- Required keys: `id`, `plugin`, `category`, `title`, `status`, `message`, `details`, and `remediation`.
- `plugin` must match the registered plugin slug (`[a-z0-9_]{1,64}`). `id` must match `[a-z0-9_.]{1,128}`, start with `<plugin>.`, and not collide with an existing core or plugin check ID.
- `status` must be `ok`, `warn`, `fail`, or `info`. `ok` maps to `pass` in Doctor reports; `info` is informational and does not trigger failures in CLI, Nagios, Prometheus, or scheduled alerts.
- `category` (up to 64 bytes) and `title` (up to 256 bytes) must be non-empty strings without control characters. `message` (non-empty, up to 2048 bytes) and `remediation` (up to 2048 bytes) must be strings.
- `details` accepts a string (up to 8192 bytes) or a scalar/nested array (max depth 4, JSON-encoded up to 16384 bytes; objects and resources are rejected).
- Optional support-bundle attachments require a non-empty `title` (up to 128 bytes, no control characters) and a `content` string up to 65536 bytes (64 KiB).

Doctor enforces limits of 32 checks and 8 attachments per plugin (64 plugin checks and 32 attachments total). Each hook executes inside its own `try`/`catch` boundary so exceptions or non-array payloads are redacted and logged to the Cacti log (`DOCTOR` facility) without affecting core checks or other plugins. Malformed descriptors are rejected and logged while valid ones from the same plugin still run. Plugin checks are always read-only (`repairable: false`), and string values plus sensitive associative keys are redacted before rendering, export, or bundling. Validated plugin checks appear in the web UI, CLI text/JSON/Nagios/Prometheus output, scheduled status tracking, and support bundles.

## MCP integration (`abilities_register`)

Doctor registers the `abilities_register` hook (`doctor_abilities_register` in `doctor_abilities.php`) so `plugin_mcp` discovers its diagnostic abilities when both plugins are enabled. Doctor registers the `diagnostics` category (`Diagnostics`) and two read-only, non-destructive, idempotent abilities:

| Ability ID | Optional arguments | Output |
|---|---|---|
| `doctor-run-checks` | `category` (string, max 64 chars), `status` (`pass`, `ok`, `warn`, `fail`, `info`) | `summary` (`total`, `pass`, `warn`, `fail`, `info`) and up to 256 redacted `findings` (`id`, `plugin`, `category`, `title`, `status`, `message`, `remediation`) |
| `doctor-list-checks` | `category` (string, max 64 chars), `plugin` (string, max 64 chars) | Up to 256 `checks` (`id`, `plugin`, `category`, `title`) covering all 45 built-in checks plus enabled plugin checks |

Both abilities are strictly read-only and never run repairs. In addition to `plugin_mcp`'s own realm and ability exposure controls (plugin abilities start hidden in MCP until an administrator exposes them), Doctor requires the token owner to hold **Doctor Viewer** or a higher Doctor realm. `doctor-run-checks` scopes `devices.health` to the token owner's allowed devices, includes `logging.recent_errors` only when the user holds Cacti realm 18 or 19, omits `filesystem.rrd_files`, and includes device-scoped `filesystem.rrd_stale` only for **Doctor Operator** or **Doctor Administrator**.

## Requirements

| Cacti | PHP | Notes |
|---|---|---|
| 1.2.20 | 5.4 or newer | Doctor's own code is PHP 5.4 compatible so it can diagnose legacy systems before an upgrade |
| 1.2.31 | 8.0 or newer | Cacti's `composer.json` requires `>=8.0` |
| Current 1.2.x | 8.2 or newer | Cacti's `composer.json` requires `>=8.2` |
| `develop` (1.3) | 8.3 or newer | Cacti's `composer.json` requires `^8.3` |

The **PHP compatibility with installed Cacti** row compares the running PHP version with the PHP requirement in Cacti's own root `composer.json`, including the upper bound of a caret constraint such as `^8.3`. The configured PHP CLI executable is checked against the same requirement. Doctor recognizes the `>=` and `^` constraint forms used by these Cacti packages. An unreadable, malformed, missing, or unrecognized requirement produces a warning; Cacti 1.2.20–1.2.30 installations without a manifest retain their documented PHP 5.4 installer floor. Doctor's own PHP 5.4 compatibility does not establish compatibility with a newer Cacti installation.

The **PHP upstream security support** row answers a separate question: does that PHP release branch still receive security fixes from the PHP project? It reports the branch's published security-support end date and warns after that date. For example, PHP 8.1 can meet an older Cacti installation's runtime requirement while no longer receiving upstream security fixes. A passing result does not mean the installed patch release is current, and Doctor cannot determine whether an OS vendor supplies backported fixes.

Support dates are bundled with Doctor from the [PHP support schedule](https://www.php.net/supported-versions.php) and [end-of-life list](https://www.php.net/eol.php), last checked on 2026-11-08. Unknown branches and prereleases produce a warning rather than an assumed pass. No network request is made during diagnostics. Update Doctor's support data when PHP publishes a new schedule. Existing JSON/monitoring IDs `php.version` and `php.security_baseline` are unchanged.

## Development

The unit suite uses Pest and static analysis uses PHPStan (level 6), both on PHP 8.2 or newer:

```console
composer install
composer phpstan
composer test
```

The tests replace the Cacti functions Doctor calls with small stand-ins in `tests/CactiStubs.php`, so they run without a Cacti installation.

GitHub Actions runs five kinds of checks on every push and pull request:

- Release packaging contract tests (`tests/test_release.py`) and an archive build (`tools/build_release.py`).
- `locales/build_gettext.sh --check`, which fails on a stale translation template, an incomplete or fuzzy catalog, or a compiled catalog that differs from its source.
- `php -l` on every PHP file under PHP 5.4, 5.6, 7.0, 7.1, 7.4, and 8.0 through 8.4.
- `composer phpstan` (PHPStan level 6) and `composer test` (Pest unit suite) on PHP 8.2, 8.3, and 8.4.
- Seven integration jobs that install Cacti 1.2.20, the current 1.2.x branch, and `develop` against MySQL and MariaDB, with both cmd.php and Spine. Each job installs and enables the plugin, runs the full CLI report, and checks the report schema, summary totals, expected statuses, and the exact set of failures. It then breaks a binary path and the poller timestamp, confirms both are reported, restores them, exercises the repair and its confirmation, and runs disable, enable, uninstall, and reinstall. The JSON report is kept as an artifact when a job fails.

## Contributing

Pull requests go to `develop`. Keep production files PHP 5.4 compatible and use Cacti's style: tabs, single-quoted strings, and Cacti helpers such as `read_config_option()` and `db_fetch_cell()`. Add a unit test for each behavior change, sign off your commits (`git commit -s`), and add a line to `CHANGELOG.md`.

### Translations

Wrap every user-visible message in `__('...', 'doctor')` (or `__n()`, `__x()`, `__esc()`), and give a sentence that contains a value a single format string with sequential `%s`/`%d` placeholders rather than concatenating pieces. Cacti's `__()` formats a message only when it contains a format specifier and does not support positional `%1$s` forms. It also turns `%%` into `%` before formatting, so never put a literal percent sign in a message: pass the value with its sign as an argument (`__('Usage: %s', '50%', 'doctor')`). Log lines stay English: use `doctor_repair_message()` for repair text and `doctor_n_()` for messages that are logged and translated only where shown. Keep check IDs, JSON keys, status keywords, monitoring output, and log lines untranslated.

`locales/build_gettext.sh` regenerates the template `locales/po/cacti.pot`, merges it into each catalog `locales/po/<locale>.po`, and compiles `locales/LC_MESSAGES/<locale>.mo`; commit all three. CI runs `sh locales/build_gettext.sh --check`, which fails when the template is stale or a catalog misses or has a fuzzy entry, a placeholder differs, or a compiled file is out of date. A changed message therefore needs its translations updated in the same pull request. It needs GNU gettext (`xgettext`, `msgmerge`, `msgfmt`, `msgunfmt`). A new language is a new `<locale>.po` named as Cacti names its locales (for example `pt-BR`).

## Security

Report vulnerabilities privately as described in [SECURITY.md](SECURITY.md), not in public issues.

## License

Copyright (C) 2026 Thomas Vincent. Released under the GNU General Public License, version 2 or later. See [LICENSE](LICENSE).
