# Releasing Doctor

Doctor uses [Semantic Versioning 2.0.0](https://semver.org/spec/v2.0.0.html).
`INFO` is the version source of truth. Tags are `vMAJOR.MINOR.PATCH`, optionally
followed by a prerelease identifier such as `-rc.1` and build metadata such
as `+build.1`. Before 1.0, breaking changes
increment the minor version; compatible fixes increment the patch version.
After 1.0, incompatible changes increment major, compatible features increment
minor, and compatible fixes increment patch.

The compatibility contract includes supported Cacti/PHP versions, CLI options
and exit codes, report check IDs and JSON fields, monitoring output, settings,
and plugin lifecycle behavior. Document changes to these contracts in the
changelog. Never move an existing release tag or replace published assets.

## Roadmap

Before 1.0:

- Verify Doctor with an account that can see only some devices. Run the checks as
  a Doctor Operator with limited device access and select **Polling is slow**.
  Confirm that the device report lists only permitted devices, with undated
  outages last and no query errors. CI covers the order and the query, but only
  as `admin`.
- Resolve [#59](https://github.com/somethingwithproof/plugin_doctor/issues/59).
  Since 0.7.0, Doctor says why it refuses the configured PHP binary. The reporter's
  web server runs PHP as root, which Doctor does not support.

## Rehearse an upgrade and rollback

Use an isolated staging copy with the previous release enabled. Pause
pollers and other normal writers before recording the baseline. Record
the installed version in `plugin_config`, enabled hooks, realm grants,
each JSON check’s `id` and `status`, and monitoring exit codes. Save the
[poll timestamps](#check-freshness-after-a-pause) with this baseline. Back up the
Cacti database and the `plugins/doctor` directory together. Keep normal
writers paused through the paired restore and baseline comparison.

Install the candidate with Doctor enabled. Load a Cacti page on the primary
server so the `config_arrays` hook synchronizes the installation. Check that
the installed version matches `INFO`. Compare the hooks, grants and
diagnostic results with the baseline. Account for [the polling
pause](#check-freshness-after-a-pause) and investigate any other changes
before continuing.

Keep normal writers paused. Restore both backups together in staging and
repeat the checks. Restoring only the 0.7.0 files after an upgrade to 0.7.1
left the installed version at 0.7.1 in the database. A database restore
also rolls back unrelated Cacti writes since the backup. Plan for those
writes before a production rollback. After comparing the restored state,
resume staging polling and [verify freshness](#check-freshness-after-a-pause)
before finishing the rehearsal.

### Check freshness after a pause

For each backup, record when polling stopped, the polling interval and
the result of this query on the primary Cacti database. Save the result
outside the database alongside the matching backup. Include the status
and detail of `poller.freshness` and `database.clock` from the same check run.

```sql
SELECT UNIX_TIMESTAMP() AS recorded_at, UNIX_TIMESTAMP(last_update) AS last_poll
FROM poller WHERE id = 1;
```

Doctor reports a `poller.freshness` failure when the last completed main
poll is older than three polling intervals or 15 minutes, whichever is
longer. A planned pause can therefore change a passing result and the
monitoring exit code. A missing or zero timestamp produces a warning, as
can happen before the first completed poll. Remote pollers and deferred
RRD writes can also fall behind.

If Doctor cannot read the poller data or the last report is ahead of
the PHP clock, it warns and marks freshness as `not_assessed`. Check
database access and compare the stored timestamp with the PHP clock.
A stale remote still fails `poller.remote` even if another remote has a
future timestamp. The details identify both pollers.

If you pause again for recovery, save the new pause time, interval, query
result and current check statuses before restoring. Investigate failures
that predate either pause using the records from that time.

Immediately after a database restore, compare `last_poll` with the value
saved with that backup. An older backup can restore an earlier completed
poll even if polling was healthy until recovery. Use the saved Doctor
result to assess freshness at backup time. Doctor measures age with the
PHP clock. The query’s `recorded_at` uses the database clock. Investigate
clock differences, unexpected timestamps and any other unexplained changes
before resuming operation.

Run the query again just before restarting polling, after any reconciliation.
Verify that a new main poll completes after restart and advances
`last_poll`. Repeat `php plugins/doctor/cli/doctor.php --json`
and the same monitoring commands used for the baseline. Confirm that
`poller.freshness` passes. Recheck affected remote pollers and RRD files
after their next scheduled collection or write. Investigate missed
updates or persistent differences before declaring recovery.

## First diagnosis in staging

Install and enable Doctor in Cacti and grant the appropriate Doctor realm.
For a first check, run `php plugins/doctor/cli/doctor.php --json` from the
Cacti root as the poller account. Look for a `checks` array in the report.
If the CLI works but a web run fails to start, check **Settings > Paths**
and confirm the web server account can execute the configured PHP file.
When Doctor refuses that binary, look for the reason under `DOCTOR` in
the Cacti log. The web server and CLI can use different PHP
configurations. Check the web runtime for disabled functions such as
`proc_open` and `proc_terminate`.

## Prepare and publish

1. Create a release PR against `develop`. Update `INFO` and add a dated version
   heading and notes in `CHANGELOG.md`. Keep `Unreleased` for later work.
2. Run `composer test`, `python3 -m unittest discover -s tests -p 'test_release.py' -v`,
   and the repository CI matrix. Resolve review findings and merge only when
   the current revision passes the required checks.
3. Check out the exact merged release commit, run the [package preview](#packages)
   and verify both checksums. Then [sign and push the tag](#sign-and-push-the-tag).
4. The Release workflow runs the existing syntax, unit, packaging, and Cacti
   integration jobs at the tagged revision. It publishes only after all pass.
   It validates the tag against `INFO` and the changelog, builds packages,
   uploads them into a draft, and publishes that draft after upload succeeds.
   Tags containing prerelease identifiers produce GitHub prereleases.
5. Verify the published assets and download checksums. Install the package in
   staging, then [prepare the production upgrade](#prepare-the-production-upgrade).

A failed upload leaves a draft that a workflow rerun can complete. A published
release is never overwritten. Account billing or other service failures are
blocking failures, not permission to skip tests or publish a passing status.

## Packages

The release contains `doctor-VERSION.tar.gz`, `doctor-VERSION.zip`,
`SHA256SUMS`, and `release.json` with the source commit and archive hashes.
Both archives unpack into `doctor/`, ready to place under Cacti's `plugins/`.
They contain runtime files, logos, translation catalogs (`locales/po` and the compiled `locales/LC_MESSAGES`), and user documentation. Git metadata,
development dependencies, tests, workflow files, and untracked files are excluded.
GitHub's automatically generated source archives are not the installable packages.

Releases after 0.7.2 also have a signed build attestation, which shows that this
repository's release workflow built the archive. To check one:

```console
gh attestation verify FILE --repo somethingwithproof/plugin_doctor \
  --signer-workflow somethingwithproof/plugin_doctor/.github/workflows/release.yml
```

For a local preview using Python 3.10 or newer, start at the repository root.
Choose an unused output directory in `output`. The commands read the version
from the committed `INFO` file and set `preview` only after both checksums pass.

```sh
unset preview
output=dist
version=$(git show HEAD:INFO | python3 -c '
import configparser, sys
info = configparser.ConfigParser(interpolation=None)
info.read_file(sys.stdin)
print(info["info"]["version"])
') &&
python3 tools/build_release.py --tag "v$version" --output "$output" &&
  (CDPATH= cd "$output" && shasum -a 256 -c SHA256SUMS) &&
  preview=$output
```

The builder excludes uncommitted edits. Archive ordering and timestamps
are stable for a given commit and build toolchain. You may attach previews to a
draft for review. Check CI separately and rebuild from the final merged tag.

## Prepare the production upgrade

[Rehearse the paired restore](#rehearse-an-upgrade-and-rollback) in staging.
In production, pause pollers and other normal writers before recording
a separate production baseline. Save the installed version in
`plugin_config`, enabled hooks, realm grants, each JSON check’s `id` and
`status`, monitoring exit codes and the [poll timestamps](#check-freshness-after-a-pause).
Back up the production Cacti database and the existing `plugins/doctor`
directory together.

Keep normal writers paused. Install the verified package with Doctor
enabled, then load a Cacti page on the primary server so the
`config_arrays` hook synchronizes the installation. Verify that the
version in `plugin_config` matches `INFO`. Compare hooks, grants and
monitoring results with the production baseline. Follow the
[freshness checks](#check-freshness-after-a-pause) before and after
resuming production polling.

## Recover from a failed production upgrade

Pause pollers and other writers. Save the [pre-restore poll record](#check-freshness-after-a-pause).
Preserve the failed installation and database for recovery. Identify any
writes since the pre-upgrade backup.
Restoring the database discards those writes across Cacti, including
changes unrelated to Doctor. If you cannot preserve or reconcile them,
stop and work with the database administrator before restoring.

Use the rehearsed recovery procedure to restore the previous
`plugins/doctor` directory and its matching database backup together.
Check the restored `last_poll` against the production backup record before
reconciling later writes. Then verify that `INFO` and the installed version
agree. Check hooks, grants and monitoring results against the production
baseline. Repeat the [freshness checks](#check-freshness-after-a-pause)
around the restart.

## Sign and push the tag

Stay in the same shell and repository root. Check the version in
`$preview/release.json` against the release PR. The commands stop if the
preview is missing or its commit differs from `HEAD`. Fetch existing tags
first so Git refuses a duplicate locally.

```sh
test -n "${preview:-}" &&
git fetch origin --tags &&
git merge-base --is-ancestor HEAD origin/develop &&
tag=$(python3 -c '
import json, sys
with open(sys.argv[2]) as manifest:
    release = json.load(manifest)
if release["commit"] != sys.argv[1]:
    sys.exit("Rebuild the preview for this commit")
print(release["tag"])
' "$(git rev-parse HEAD)" "$preview/release.json") &&
git tag -s "$tag" -m "Doctor ${tag#v}" &&
git verify-tag "$tag" &&
git push origin "refs/tags/$tag"
```
