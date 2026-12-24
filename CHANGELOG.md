# Changelog

## Unreleased

- Sign release archives with a build attestation, so you can check that the release workflow built them.
- Link the quick start from the README and correct the plugin menu name in all languages.

## 0.7.2 - 2026-12-24

- Keep PHP notices out of report output. A notice from Cacti or a plugin could make web checks fail with an invalid report when the PHP CLI had no `php.ini`.
- Add a quick start guide in `docs/quick-start.md`.

## 0.7.1 - 2026-12-22

- Refresh the installed Doctor version in Cacti after an enabled upgrade completes. Retry incomplete hook registration without changing existing realm grants.
- Log web diagnostic failures under `DOCTOR` with the process error, exit status or invalid report reason. Keep CLI output out of the log (#59).
- Keep scheduled checks on their normal cadence when the poller refuses to start an alert-only retry.
- Ignore hyphens in build metadata when determining whether a release is a prerelease.
- Warn when a main or remote poller reports a future timestamp or Doctor cannot read its data. A stale remote poller still fails the check.
- Warn when Doctor cannot read the main poller run time, output backlog or Boost queue size. A late Boost flush still fails the check.
- Report an unreadable RRD inventory as an unassessed warning. Keep unassessed warnings eligible for scheduled email and retries even when an exception covers the same check.

## 0.7.0 - 2026-12-08

- Add the `doctor_register_checks` hook for diagnostic checks from enabled plugins. Expose read-only `doctor-list-checks` and `doctor-run-checks` MCP abilities with results scoped to the token owner's Cacti permissions.
- Expand the packaged translations to 53 locales and include localized READMEs.
- Keep scheduled checks on their configured cadence instead of slipping one polling cycle per run, treat results as current for the interval plus one polling cycle, and back off retries after incomplete runs.
- Sample RRD freshness and RRD file checks on an hourly rotation and assess the sampled files, instead of reporting a permanent unassessed warning above 500 data sources or when any file is missing.
- Fall back to cumulative database counters when a scheduled interval is too quiet, and reject intervals that span a restart or `FLUSH STATUS`.
- Keep stale-RRD acknowledgments valid while file ages change, keep long quoted secrets within PCRE limits, and withhold text or refuse a support bundle when redaction cannot complete.
- Keep scheduled runs completing when many checks change at once on Cacti before 1.2.26: the alert email lists the most severe changes and counts the rest.
- Report an unreadable Cacti log as a warning that was not assessed, show a message when an acknowledgment is refused, and apply the launch throttle after a refused scheduled launch.
- Respect the 2048-character settings column before Cacti 1.2.26, group Prometheus metric families, sort undated web device outages last, show real categories to Viewers, and correct the log-excerpt realm and CLI exit-status documentation.

## 0.6.1 - 2026-11-17

- Add Hindi and Arabic catalogs and translated user guides.

## 0.6.0 - 2026-11-17

- Add expiring repair previews, structured audit history, symptom investigations, scoped stale-RRD checks with deferred-write allowances, and expiring accepted warnings that preserve observed health.

- Add Viewer, Operator and Administrator realms with scoped/redacted reports, bounded diagnostic runs, personal acknowledgments, repair confirmation and permission-gated settings. Preserve existing Doctor grants as Administrator.

- Add translations into Spanish (`es-ES`), French, German, Simplified Chinese, and Japanese, plus a Latin American Spanish catalog (`es-419`) that Cacti cannot select until it adds that locale. Check summaries and details, repairs, alert email text, settings, and CLI messages are translated; check IDs, JSON keys and statuses, monitoring output, and log lines are unchanged. Release packages include `locales/po` and `locales/LC_MESSAGES`.
- Refresh diagnostic and settings screenshots; warn when Cacti 1.2.31 is missing its required PHP manifest.
- Check web/CLI PHP against the installed Cacti package requirement, and explain PHP upstream security support with branch end dates separately from compatibility.

## 0.5.1 - 2026-11-08

- Add native MySQL/MariaDB health analysis and conditional tuning advice for connections, InnoDB reads and log waits, temporary tables, thread creation, and slow statements. Defer cumulative advice for short or invalid samples; never modify database settings.
- Mask complete quoted secrets and URL credentials in support bundles, including multiline YAML, doubled single quotes, escaped or unfinished quotes, and embedded `@` characters.
- Keep adjacent log records separate while redacting truncated values and indented continuations.
- Add validated SemVer release packages, checksums, and installation screenshots.
- Render diagnostic results as native Cacti table rows and columns.

## 0.5.0 - 2026-10-22

- Run the checks on a schedule after the poller, log every status change, and email alerts through Cacti's mailer.
- Add `--format=nagios` and `--format=prometheus` CLI output for external monitoring.
- Add `--bundle=PATH` to write a private support bundle with secrets masked.
- Remove Doctor's settings on uninstall.
- Report down and recovering devices, and fail when most devices are down at once.
- Make the poller run time, disk space, clock drift, and log size thresholds configurable.

## 0.4.0 - 2026-10-21

- Execute configured binaries only when their file names match the expected program, and never as root; warn instead of running anything else.
- Warn when Doctor runs as root and refuse repairs in that case.
- Require PHP 8.3 for Cacti 1.3 and take the RRDtool floor from Cacti's supported versions, so RRDtool 1.7 passes on develop.
- Warn instead of failing below the database versions Cacti recommends (MariaDB 10.11 or MySQL 8.4 on 1.3, 5.6 on 1.2), and below Net-SNMP 5.9 on 1.3 only.
- Accept every poller interval Cacti offers, including 15 seconds.
- Detect an unfinished upgrade, enabled plugins with missing files, poller runs that outlast the interval, stale poller output, and remote pollers that stopped reporting.
- Check Boost flushes, missing RRD files, RRA disk space, database clock drift, the Spine configuration, InnoDB safety settings, and recent log errors.
- Report an unset `date.timezone` and use Cacti's 400M (800M before PHP 7) memory recommendation.
- Measure poller freshness from the last completed run instead of the last start.
- Follow the configured log file and Cacti 1.3 path overrides for runtime directories.
- Keep PHP startup warnings from breaking the CLI extension check.
- Warn when `include/config.php` is world-readable.
- Verify that each repaired runtime directory is a writable directory before reporting success.
- Limit the runtime-directory repair to Cacti's own cache, log, and RRA directories, and skip ones that are already writable.

## 0.3.0 - 2026-09-06

- Support PHP 5.4-compatible parsing for legacy Cacti 1.2.x diagnostics.
- Select the PHP prerequisite floor from the installed Cacti branch.
- Warn when PHP is below the recommended maintained security baseline.
- Add CI syntax coverage for legacy PHP without lowering the Cacti 1.3.x requirement.
- Validate the complete diagnostic JSON contract and reject unexpected failures in integration jobs.
- Exercise real Spine discovery, controlled prerequisite failures, recovery, repair confirmation, and the full plugin lifecycle in CI.

## 0.2.0 - 2026-09-06

- Align prerequisite checks with Cacti's installer requirements.
- Check required and recommended PHP extensions and runtime configuration.
- Check database version, character set, and timezone-table access.
- Check all required executables and their minimum versions, and require Spine when selected.
- Check configuration-file permissions, log health, and poller configuration.
- Remove a dependency on an HTML escaping helper unavailable in supported Cacti releases.

## 0.1.0 - 2026-09-06

- Initial diagnostic dashboard and CLI.
- Add checks for runtime, database, filesystem, RRDtool, and poller health.
- Add a confirmed, allow-listed runtime-directory repair.
